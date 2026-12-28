<?php

namespace App\Support;

use App\Models\Contract;
use App\Models\ContractPeriod;
use App\Models\Document;
use App\Models\Expense;
use App\Models\Renewal;
use App\Models\RenewalRecord;
use App\Models\Setting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Maintenance contracts with their billing periods, and services that have to be renewed. */
class Maintenance
{
    public static function step(Carbon $from, int $every, string $unit, int $times = 1): Carbon
    {
        $n = $every * $times;

        return match ($unit) {
            'day'   => $from->copy()->addDays($n),
            'week'  => $from->copy()->addWeeks($n),
            'year'  => $from->copy()->addYearsNoOverflow($n),
            default => $from->copy()->addMonthsNoOverflow($n),
        };
    }

    /** The name of a cycle, such as "Every 3 months". */
    public static function cycle(int $every, string $unit): string
    {
        return $every === 1 ? 'Every '.$unit : 'Every '.$every.' '.config('work.units')[$unit];
    }

    /** Which choice in the form a stored cycle belongs to. */
    public static function cycleKey(int $every, string $unit): string
    {
        foreach (config('work.cycles') as $key => [, $e, $u]) {
            if ($e === $every && $u === $unit) {
                return $key;
            }
        }

        return 'custom';
    }

    /* ── Contracts ── */

    /**
     * Writes the billing periods. With $rebuild the ones without an invoice are made again, for example after a
     * change of amount. Without it only missing ones are added, so it can run any number of times.
     */
    public static function plan(Contract $contract, bool $rebuild = false): void
    {
        DB::transaction(function () use ($contract, $rebuild) {
            $c = Contract::lockForUpdate()->findOrFail($contract->id);
            if ($rebuild) {
                $c->periods()->whereNull('document_id')->whereNull('skipped')->delete();
            }
            $have = $c->periods()->get(['starts_on', 'ends_on']);
            $until = $c->end_date ?? today()->max($c->start_date)->copy()->addYear();
            if ($c->status === 'ended') {
                $until = $until->min(today());
            }
            for ($n = 0; $n < 1000 && ($start = self::step($c->anchor, $c->every, $c->unit, $n))->lte($until); $n++) {
                if ($start->lt($c->bill_from) || $have->contains(fn ($p) => $start->between($p->starts_on, $p->ends_on))) {
                    continue;
                }
                // Counted from the first day each time, so the 31st does not slip to the 28th for good
                $end = self::step($c->anchor, $c->every, $c->unit, $n + 1)->subDay();
                $c->periods()->create(['starts_on' => $start, 'ends_on' => $c->end_date ? $end->min($c->end_date) : $end, 'due_on' => $start->copy()->addDays($c->due_days), 'amount' => $c->amount]);
            }
        });
        $contract->unsetRelation('periods');
    }

    /** Saves changes to a contract. What was already invoiced stays as it is. */
    public static function change(Contract $contract, array $data): void
    {
        DB::transaction(function () use ($contract, $data) {
            $contract->fill($data);
            $kept = $contract->periods()->where(fn ($q) => $q->whereNotNull('document_id')->orWhereNotNull('skipped'))->max('ends_on');
            if ($contract->isDirty('start_date')) {
                if ($kept) {
                    throw new \DomainException('The start date cannot change after the first period was invoiced or left out.');
                }
                $contract->anchor = $contract->start_date;
            }
            if ($contract->isDirty(['client_id', 'currency']) && $contract->periods()->whereNotNull('document_id')->exists()) {
                throw new \DomainException('The client and currency cannot change after the first invoice. End this contract and add a new one.');
            }
            if ($contract->isDirty(['every', 'unit'])) {
                $contract->anchor = $kept ? Carbon::parse($kept)->addDay() : $contract->start_date;
            }
            if ($contract->status === 'ended' && $contract->isDirty('end_date') && (! $contract->end_date || $contract->end_date->gte(today()))) {
                $contract->status = 'active'; // extended
            }
            $contract->save();
            self::plan($contract, true);
        });
    }

    public static function setStatus(Contract $contract, string $status): void
    {
        DB::transaction(function () use ($contract, $status) {
            $c = Contract::lockForUpdate()->findOrFail($contract->id);
            if ($status === 'active') {
                if ($c->end_date?->lt(today())) {
                    throw new \DomainException('The end date has passed. Set a later end date to continue this contract.');
                }
                if ($c->paused_on) {
                    $c->periods()->whereNull('document_id')->whereNull('skipped')->where('starts_on', '>=', $c->paused_on->toDateString())->where('starts_on', '<', today()->toDateString())->update(['skipped' => 'The contract was paused']);
                }
            }
            if ($status === 'ended') {
                $c->end_date = $c->end_date ? $c->end_date->min(today())->max($c->start_date) : today()->max($c->start_date);
            }
            $c->status = $status;
            $c->paused_on = $status === 'paused' ? today() : null;
            $c->save();
            self::plan($c, $status === 'ended');
            $contract->refresh();
        });
    }

    /** Makes the invoice for one period. The same period can never have two. */
    public static function bill(ContractPeriod $period): Document
    {
        return DB::transaction(function () use ($period) {
            $c = Contract::with('client')->lockForUpdate()->findOrFail($period->contract_id);
            $period = ContractPeriod::lockForUpdate()->findOrFail($period->id);
            if ($period->document_id) {
                throw new \DomainException('This period already has an invoice.');
            }
            if ($c->status === 'draft') {
                throw new \DomainException('Activate the contract first.');
            }
            $client = $c->client;
            $doc = new Document([
                'type' => 'invoice', 'number' => Document::nextNumber('invoice'), 'title' => $c->title, 'client_id' => $c->client_id, 'project_id' => $c->project_id, 'client_name' => $client->name,
                'status' => $c->invoicing === 'issue' ? 'pending' : 'draft', 'issue_date' => today(), 'due_date' => $period->due_on->max(today()), 'currency' => $c->currency,
                'data' => array_filter([
                    'client_company' => $client->company, 'client_email' => $client->email, 'client_phone' => $client->phone, 'client_address' => $client->address,
                    'items' => [['name' => $c->title, 'details' => collect([$period->label, $c->website])->filter()->implode("\n"), 'qty' => 1, 'price' => (float) $period->amount]],
                    'tax' => (float) $c->tax ?: null, 'payment' => Document::where('type', 'invoice')->latest('id')->first()?->data['payment'] ?? null,
                ]),
            ]);
            $doc->created_by = Audit::$system ? $c->created_by : (auth()->id() ?? $c->created_by);
            $doc->save();
            $period->update(['document_id' => $doc->id, 'skipped' => null]);

            return $doc;
        });
    }

    /** Invoices every period of an active contract that has begun, or begins within the lead time. */
    public static function billDue(Contract $c): int
    {
        if ($c->status !== 'active') {
            return 0;
        }

        return $c->periods()->whereNull('document_id')->whereNull('skipped')->where('starts_on', '<', today()->addDays($c->lead_days + 1)->toDateString())->get()->each(fn ($period) => self::bill($period))->count();
    }

    /** The daily run: adds periods, prepares the invoices that are due and ends finished contracts. */
    public static function daily(): int
    {
        $made = 0;
        foreach (Contract::where('status', 'active')->get() as $c) {
            try {
                self::plan($c);
                $made += self::billDue($c);
                if ($c->end_date?->lt(today())) {
                    $c->update(['status' => 'ended']);
                }
            } catch (\Throwable $e) {
                report($e); // one contract with a problem must not stop the others
            }
        }

        return $made;
    }

    /* ── Renewals ── */

    /** @return array<int, int> the general reminder days */
    public static function reminderDays(): array
    {
        $saved = once(fn () => json_decode((string) Setting::get('renewal_reminders', ''), true));

        return is_array($saved) ? $saved : config('work.default_reminders');
    }

    /** Records a renewal that really happened: history, next date and, when the company pays, the cost. */
    public static function renew(Renewal $renewal, array $data): RenewalRecord
    {
        return DB::transaction(function () use ($renewal, $data) {
            $r = Renewal::lockForUpdate()->findOrFail($renewal->id);
            $to = Carbon::parse($data['to_date']);
            if ($r->status !== 'active') {
                throw new \DomainException('This service is cancelled. Make it active again first.');
            }
            if ($r->expires_on->toDateString() !== $data['from_date']) {
                throw new \DomainException('This renewal was already confirmed. The next date is '.$r->expires_on->format('j M Y').'.');
            }
            if ($to->lte($r->expires_on)) {
                throw new \DomainException('The new date must be later than '.$r->expires_on->format('j M Y').'.');
            }
            $cost = round((float) ($data['cost'] ?? 0), 2);
            $bill = $r->paid_by === 'company' && $cost > 0 ? Expense::create([
                'title' => 'Renewal of '.$r->name.' until '.$to->format('j M Y'), 'account_id' => Ledger::account(config('work.renewal_accounts')[$r->type])->id, 'vendor_id' => $r->vendor_id, 'project_id' => $r->project_id,
                'currency' => $r->currency, 'amount' => $cost, 'date' => $data['renewed_on'], 'due_date' => $data['renewed_on'], 'reference' => $data['reference'] ?? null,
            ]) : null;
            $record = $r->records()->create(['from_date' => $r->expires_on, 'to_date' => $to, 'renewed_on' => $data['renewed_on'], 'currency' => $r->currency, 'cost' => $cost, 'confirmation' => $data['confirmation'], 'reference' => $data['reference'] ?? null, 'expense_id' => $bill?->id, 'confirmed_by' => auth()->id()]);
            $r->update(['expires_on' => $to] + ($cost > 0 ? ['cost' => $cost] : []));
            $renewal->refresh();

            return $record;
        });
    }

    /** Takes back the latest confirmation, for one made by mistake. */
    public static function undo(Renewal $renewal): void
    {
        DB::transaction(function () use ($renewal) {
            $r = Renewal::lockForUpdate()->findOrFail($renewal->id);
            $last = $r->records()->first() ?? throw new \DomainException('There is no renewal to undo.');
            if ($last->expense && $last->expense->state !== 'void') {
                throw new \DomainException('Cancel '.$last->expense->number.' under Expenses first, then undo this renewal.');
            }
            $last->delete();
            $r->update(['expires_on' => $last->from_date]);
        });
    }
}
