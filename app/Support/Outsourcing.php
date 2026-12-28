<?php

namespace App\Support;

use App\Models\Engagement;
use App\Models\Expense;
use Illuminate\Support\Facades\DB;

/** Work done by third parties. The agreed cost is one expense, which carries the payments, ledger and project profit. */
class Outsourcing
{
    /** What can follow each state. */
    private const NEXT = [
        'planned' => ['started'], 'active' => ['submitted', 'approved'], 'review' => ['revision', 'approved'], 'revision' => ['submitted', 'approved'], 'approved' => ['reopened'], 'cancelled' => [],
    ];

    private const STATE = ['started' => 'active', 'submitted' => 'review', 'revision' => 'revision', 'approved' => 'approved', 'reopened' => 'active'];

    /** @return array<int, string> */
    public static function next(Engagement $e): array
    {
        return self::NEXT[$e->status];
    }

    public static function move(Engagement $engagement, string $kind, ?string $note = null): void
    {
        DB::transaction(function () use ($engagement, $kind, $note) {
            $e = Engagement::lockForUpdate()->findOrFail($engagement->id);
            if (! in_array($kind, self::NEXT[$e->status])) {
                throw new \DomainException('This cannot be done while the work is '.strtolower(config('work.engagement_statuses')[$e->status]).'.');
            }
            $e->status = self::STATE[$kind];
            if ($kind === 'approved') {
                $e->progress = 100;
            }
            $e->approved_at = $kind === 'approved' ? now() : null;
            $e->approved_by = $kind === 'approved' ? auth()->id() : null;
            $e->save();
            self::log($e, $kind, $note);
            self::syncCost($e);
            $engagement->refresh();
        });
    }

    public static function progress(Engagement $engagement, int $progress, ?string $note): void
    {
        DB::transaction(function () use ($engagement, $progress, $note) {
            $e = Engagement::lockForUpdate()->findOrFail($engagement->id);
            if (! in_array($e->status, Engagement::RUNNING)) {
                throw new \DomainException('Progress can be changed while the work is running.');
            }
            if ($e->progress !== $progress) {
                self::log($e, 'progress', trim($e->progress.'% to '.$progress.'%. '.$note));
                $e->progress = $progress;
                $e->save();
            } elseif ($note) {
                self::log($e, 'note', $note);
            }
        });
    }

    public static function change(Engagement $engagement, array $data): void
    {
        DB::transaction(function () use ($engagement, $data) {
            $e = Engagement::lockForUpdate()->findOrFail($engagement->id);
            if ($e->status === 'cancelled') {
                throw new \DomainException('Cancelled work cannot be changed.');
            }
            $e->fill($data);
            if ($e->isDirty('vendor_id') && (float) $e->expense?->paid > 0) {
                throw new \DomainException('This third party was already paid, so the work cannot move to another one. Cancel it and add new work.');
            }
            $e->save();
            self::syncCost($e);
        });
    }

    /** Keeps the expense equal to what was agreed. */
    private static function syncCost(Engagement $e): void
    {
        $e->load(['expense', 'vendor']);
        if ($e->status === 'planned' || $e->status === 'cancelled') {
            return;
        }
        $data = [
            'title' => $e->title, 'account_id' => Ledger::account(in_array($e->vendor->type, ['freelancer', 'contractor']) ? 'freelancers' : 'outsourcing')->id, 'vendor_id' => $e->vendor_id, 'project_id' => $e->project_id,
            'currency' => $e->currency, 'amount' => $e->agreed_cost, 'date' => $e->start_date, 'due_date' => $e->pay_by ?? $e->deadline,
        ];
        if ($e->expense) {
            if ((float) $e->agreed_cost <= 0) {
                throw new \DomainException('The agreed cost cannot be removed once the work is confirmed. Cancel the work instead.');
            }
            $e->expense->update($data);
        } elseif ((float) $e->agreed_cost > 0) {
            $expense = new Expense($data);
            $expense->engagement_id = $e->id;
            $expense->save();
        }
    }

    /** Ends the work early. $final is what the third party keeps; the rest of the agreed cost is dropped. */
    public static function cancel(Engagement $engagement, string $reason, float $final = 0): void
    {
        DB::transaction(function () use ($engagement, $reason, $final) {
            $e = Engagement::lockForUpdate()->findOrFail($engagement->id);
            if (in_array($e->status, ['cancelled', 'approved'])) {
                throw new \DomainException($e->status === 'approved' ? 'Approved work cannot be cancelled. Reopen it first.' : 'This work was already cancelled.');
            }
            if ($expense = $e->expense) {
                if (Ledger::cents($final) < Ledger::cents($expense->paid)) {
                    throw new \DomainException(Finance::show($e->currency, $expense->paid).' was already paid. The final cost cannot be lower.');
                }
                if (Ledger::cents($final) > Ledger::cents($expense->amount)) {
                    throw new \DomainException('The final cost cannot be higher than the agreed cost.');
                }
                $expense->update($final > 0 ? ['amount' => $final] : ['state' => 'void']);
            }
            $e->status = 'cancelled';
            $e->save();
            self::log($e, 'cancelled', $reason.($expense ? ' Final cost: '.Finance::show($e->currency, $final).'.' : ''));
        });
    }

    private static function log(Engagement $e, string $kind, ?string $body): void
    {
        $e->updates()->create(['kind' => $kind, 'body' => $body ?: null, 'user_id' => auth()->id()]);
    }
}
