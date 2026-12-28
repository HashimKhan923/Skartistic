<?php

namespace App\Support;

use App\Models\Client;
use App\Models\Document;
use App\Models\Engagement;
use App\Models\Expense;
use App\Models\FixedAsset;
use App\Models\InvoiceAdjustment;
use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Every money event. Each one runs in a single transaction and posts its own ledger entries. */
class Finance
{
    private static function c(mixed $amount): int
    {
        return Ledger::cents($amount);
    }

    public static function show(string $currency, mixed $amount): string
    {
        return $currency.' '.number_format((float) $amount, 2);
    }

    /* ── Invoices ── */

    /** Keeps the ledger equal to the invoice: a changed invoice is reversed and posted again. */
    public static function syncInvoice(Document $doc): void
    {
        $live = JournalEntry::live()->where('type', 'invoice')->where('document_id', $doc->id)->first();
        $wanted = $doc->status !== 'draft' && self::c($doc->total) > 0;
        $tax = Document::totals($doc->data ?? [])['tax'];
        $terms = sha1(json_encode([$doc->issue_date?->toDateString(), $doc->currency, self::c($doc->total), self::c($tax), (int) $doc->client_id, (int) $doc->project_id]));
        if ($wanted ? $live?->fingerprint === $terms : ! $live) {
            return;
        }
        if ($live) {
            Ledger::reverse($live, $wanted ? 'The invoice was changed' : 'The invoice went back to draft');
        }
        if ($wanted) {
            Ledger::post([
                'date' => $doc->issue_date ?? today(), 'type' => 'invoice', 'description' => 'Invoice '.$doc->number.' to '.$doc->client_name, 'reference' => $doc->number, 'currency' => $doc->currency,
                'client_id' => $doc->client_id, 'project_id' => $doc->project_id, 'document_id' => $doc->id, 'fingerprint' => $terms,
            ], [['receivable', $doc->total, 0], ['income', 0, self::c($doc->total) / 100 - $tax], ['sales_tax', 0, $tax]]);
        }
    }

    /** Works out what has been received and adjusted, and sets the status from it. */
    public static function refreshInvoice(Document $doc): void
    {
        $sum = fn (string $kind) => (float) PaymentAllocation::active()->where('document_id', $doc->id)->whereHas('payment', fn ($q) => $q->where('kind', $kind))->sum('amount');
        $notes = InvoiceAdjustment::where('document_id', $doc->id)->whereNull('voided_at')->get();
        $doc->received = round($sum('receipt') - $sum('refund'), 2);
        $doc->adjusted = round($notes->where('kind', 'debit')->sum('amount') - $notes->where('kind', '!=', 'debit')->sum('amount'), 2);
        $doc->status = match (true) {
            self::c($doc->balance) <= 0 => 'paid',
            self::c($doc->received) > 0 => 'partial',
            in_array($doc->status, ['paid', 'partial']) => 'pending',
            default => $doc->status,
        };
        $last = PaymentAllocation::active()->where('document_id', $doc->id)->whereHas('payment', fn ($q) => $q->where('kind', 'receipt'))->join('payments', 'payments.id', '=', 'payment_id')->max('payments.date');
        $doc->paid_at = $doc->status === 'paid' ? ($last ?? now()) : null;
        $doc->settling = true;
        $doc->save();
        $doc->settling = false;
    }

    /** Credit note, debit note or write-off. Tax follows in proportion, except for a write-off. */
    public static function adjustInvoice(Document $doc, array $data): InvoiceAdjustment
    {
        return DB::transaction(function () use ($doc, $data) {
            $doc = self::lockInvoice($doc->id);
            $kind = $data['kind'];
            if ($kind !== 'debit' && self::c($data['amount']) > self::c($doc->balance)) {
                throw new \DomainException('Only '.self::show($doc->currency, $doc->balance).' is still open on '.$doc->number.'. Refund the client first to credit more.');
            }
            $note = InvoiceAdjustment::create(['document_id' => $doc->id, 'kind' => $kind, 'amount' => $data['amount'], 'date' => $data['date'], 'reason' => $data['reason'], 'created_by' => $data['by'] ?? auth()->id()]);
            $tax = $kind === 'write_off' || ! (float) $doc->total ? 0 : round($data['amount'] * Document::totals($doc->data ?? [])['tax'] / $doc->total, 2);
            $net = self::c($data['amount']) / 100 - $tax;
            $entry = ['date' => $data['date'], 'currency' => $doc->currency, 'reference' => $note->number, 'notes' => $data['reason'], 'client_id' => $doc->client_id, 'project_id' => $doc->project_id, 'document_id' => $doc->id, 'event_key' => 'note:'.$note->id];
            match ($kind) {
                'credit'    => Ledger::post($entry + ['type' => 'credit_note', 'description' => 'Credit note on '.$doc->number], [['income', $net, 0], ['sales_tax', $tax, 0], ['receivable', 0, $data['amount']]]),
                'debit'     => Ledger::post($entry + ['type' => 'debit_note', 'description' => 'Debit note on '.$doc->number], [['receivable', $data['amount'], 0], ['income', 0, $net], ['sales_tax', 0, $tax]]),
                'write_off' => Ledger::post($entry + ['type' => 'adjustment', 'description' => 'Write-off on '.$doc->number], [['bad_debts', $data['amount'], 0], ['receivable', 0, $data['amount']]]),
            };
            self::refreshInvoice($doc);

            return $note;
        });
    }

    private static function voidNote(InvoiceAdjustment $note, string $reason): void
    {
        $doc = self::lockInvoice($note->document_id);
        $note->refresh();
        if ($note->voided_at) {
            throw new \DomainException('This note was already undone.');
        }
        if ($note->kind === 'debit' && self::c($doc->balance) < self::c($note->amount)) {
            throw new \DomainException('The client already paid this amount. Refund it first.');
        }
        Ledger::reverse(JournalEntry::where('event_key', 'note:'.$note->id)->firstOrFail(), $reason);
        $note->update(['voided_at' => now()]);
        self::refreshInvoice($doc);
    }

    private static function lockInvoice(int $id): Document
    {
        $doc = Document::where('type', 'invoice')->lockForUpdate()->findOrFail($id);
        if ($doc->status === 'draft') {
            throw new \DomainException($doc->number.' is still a draft. Issue it first.');
        }

        return $doc;
    }

    /** Invoices from before the ledger. A paid one has no known account, so its money is put in a clearly named one. */
    public static function adoptExistingInvoices(): void
    {
        foreach (Document::where('type', 'invoice')->where('status', '!=', 'draft')->orderBy('id')->get() as $doc) {
            DB::transaction(function () use ($doc) {
                self::syncInvoice($doc);
                if ($doc->status === 'paid' && self::c($doc->total) > 0) {
                    $account = LedgerAccount::firstOrCreate(['name' => 'Earlier payments, account not recorded ('.$doc->currency.')', 'currency' => $doc->currency], ['group' => 'asset', 'kind' => 'other', 'notes' => 'Invoices marked paid before the ledger existed. Transfer this money to the account it is really in.']);
                    self::receive(['account_id' => $account->id, 'amount' => $doc->total, 'date' => ($doc->paid_at ?? $doc->issue_date ?? now())->toDateString(), 'method' => 'other', 'notes' => 'Marked paid before payments were recorded separately', 'request_key' => 'adopt:'.$doc->id], [$doc->id => $doc->total]);
                }
            });
        }
    }

    /* ── Money in ── */

    /**
     * One payment from a client, spread over any number of invoices. What is left over stays as the client's credit.
     *
     * @param  array<int, mixed>  $spread  invoice id => amount
     */
    public static function receive(array $data, array $spread = []): Payment
    {
        return DB::transaction(function () use ($data, $spread) {
            if ($again = self::repeated($data)) {
                return $again;
            }
            $account = self::moneyAccount($data['account_id']);
            $spread = array_filter($spread, fn ($amount) => self::c($amount) > 0);
            ksort($spread);
            $docs = array_map(fn ($id) => self::lockInvoice($id), array_combine(array_keys($spread), array_keys($spread)));
            $currency = $docs ? reset($docs)->currency : ($data['currency'] ?? $account->currency);
            $client = $data['client_id'] ?? null;
            foreach ($docs as $id => $doc) {
                if ($doc->currency !== $currency) {
                    throw new \DomainException('One payment can only cover invoices in the same currency.');
                }
                if ($client && $doc->client_id && (int) $doc->client_id !== (int) $client) {
                    throw new \DomainException($doc->number.' belongs to a different client.');
                }
                $client ??= $doc->client_id;
                if (self::c($spread[$id]) > self::c($doc->balance)) {
                    throw new \DomainException('Only '.self::show($doc->currency, $doc->balance).' is still open on '.$doc->number.'.');
                }
            }
            $withheld = self::c($data['withheld'] ?? 0);
            $total = self::c($data['amount']) + $withheld;
            $used = array_sum(array_map(self::c(...), $spread));
            if ($used > $total) {
                throw new \DomainException('The amounts per invoice add up to more than the payment.');
            }
            if ($used < $total && ! $client) {
                throw new \DomainException('Part of this payment is not used on an invoice, so choose the client whose credit it is.');
            }
            $payment = self::savePayment('receipt', $data, $account, $currency, ['client_id' => $client, 'withheld' => $withheld / 100, 'project_id' => $data['project_id'] ?? (count($docs) === 1 ? reset($docs)->project_id : null)]);
            foreach ($spread as $id => $amount) {
                $payment->allocations()->create(['document_id' => $id, 'amount' => $amount]);
            }
            $numbers = implode(', ', array_map(fn ($d) => $d->number, $docs));
            Ledger::post(self::paymentEntry($payment, 'receipt', 'Payment received'.($numbers ? ' for '.$numbers : ' in advance'), count($docs) === 1 ? array_key_first($docs) : null), [
                ...self::moneyLines($payment, $account, true), ['withholding', $withheld / 100, 0],
                ['receivable', 0, $used / 100], ['client_credit', 0, ($total - $used) / 100],
            ]);
            array_map(self::refreshInvoice(...), $docs);

            return $payment;
        });
    }

    /** Uses a client's credit on an invoice. */
    public static function allocate(Payment $payment, Document $doc, mixed $amount): void
    {
        DB::transaction(function () use ($payment, $doc, $amount) {
            $payment = Payment::where('kind', 'receipt')->whereNull('voided_at')->lockForUpdate()->findOrFail($payment->id);
            $doc = self::lockInvoice($doc->id);
            if ($doc->currency !== $payment->currency || (int) $doc->client_id !== (int) $payment->client_id) {
                throw new \DomainException('Choose an invoice of the same client and currency.');
            }
            if (self::c($amount) > min(self::c($payment->available), self::c($doc->balance))) {
                throw new \DomainException('You can use up to '.self::show($doc->currency, min($payment->available, $doc->balance)).' on '.$doc->number.'.');
            }
            $payment->allocations()->create(['document_id' => $doc->id, 'amount' => $amount]);
            Ledger::post(self::paymentEntry($payment, 'adjustment', $payment->number.' used on '.$doc->number, $doc->id, today()), [['client_credit', $amount, 0], ['receivable', 0, $amount]]);
            self::refreshInvoice($doc);
        });
    }

    /** Takes a payment off an invoice again. The money stays as the client's credit. */
    public static function release(PaymentAllocation $allocation): void
    {
        DB::transaction(function () use ($allocation) {
            $payment = Payment::where('kind', 'receipt')->whereNull('voided_at')->lockForUpdate()->findOrFail($allocation->payment_id);
            $doc = self::lockInvoice($allocation->document_id);
            $allocation->refresh();
            if ($allocation->removed_at) {
                throw new \DomainException('This was already taken off the invoice.');
            }
            if (! $payment->client_id) {
                throw new \DomainException('Link the invoice to a client first, so the credit has an owner.');
            }
            if (self::c($doc->received) < self::c($allocation->amount)) {
                throw new \DomainException('Part of this payment was already refunded.');
            }
            $allocation->update(['removed_at' => now()]);
            Ledger::post(self::paymentEntry($payment, 'adjustment', $payment->number.' taken off '.$doc->number, $doc->id, today()), [['receivable', $allocation->amount, 0], ['client_credit', 0, $allocation->amount]]);
            self::refreshInvoice($doc);
        });
    }

    /** Money back to a client: from what was paid on an invoice, or from credit left on a payment. */
    public static function refund(Document|Payment $from, array $data): Payment
    {
        return DB::transaction(function () use ($from, $data) {
            if ($again = self::repeated($data)) {
                return $again;
            }
            $account = self::moneyAccount($data['account_id']);
            $isDoc = $from instanceof Document;
            $from = $isDoc ? self::lockInvoice($from->id) : Payment::where('kind', 'receipt')->whereNull('voided_at')->lockForUpdate()->findOrFail($from->id);
            $most = $isDoc ? $from->received : $from->available;
            if (self::c($data['amount']) > self::c($most)) {
                throw new \DomainException('Up to '.self::show($from->currency, $most).' can be refunded.');
            }
            $payment = self::savePayment('refund', $data, $account, $from->currency, ['client_id' => $from->client_id, 'project_id' => $from->project_id, 'refund_of' => $isDoc ? null : $from->id]);
            if ($isDoc) {
                $payment->allocations()->create(['document_id' => $from->id, 'amount' => $data['amount']]);
            }
            Ledger::post(self::paymentEntry($payment, 'refund', 'Refund on '.$from->number, $isDoc ? $from->id : null), [[$isDoc ? 'receivable' : 'client_credit', $data['amount'], 0], ...self::moneyLines($payment, $account, false)]);
            if ($isDoc) {
                self::refreshInvoice($from);
            }

            return $payment;
        });
    }

    /* ── Money out ── */

    public static function syncExpense(Expense $expense): void
    {
        $expense->unsetRelation('account'); // the category may just have been changed
        $live = JournalEntry::live()->whereIn('type', ['expense', 'team', 'tax'])->where('expense_id', $expense->id)->first();
        $wanted = $expense->state === 'confirmed';
        $terms = sha1(json_encode([$expense->date->toDateString(), $expense->currency, self::c($expense->amount), self::c($expense->deduction), $expense->deduction_type, (int) $expense->account_id, (int) $expense->project_id, (int) $expense->vendor_id, (int) $expense->user_id]));
        if ($wanted ? $live?->fingerprint === $terms : ! $live) {
            return;
        }
        if ($live) {
            Ledger::reverse($live, $wanted ? 'The expense was changed' : 'The expense was cancelled');
        }
        if (! $wanted) {
            return;
        }
        $advance = $expense->deduction_type === 'advance' ? (float) $expense->deduction : 0;
        $cost = (self::c($expense->amount) - self::c($expense->deduction) + self::c($advance)) / 100;
        Ledger::post([
            'date' => $expense->date, 'type' => $expense->kind === 'team' ? 'team' : (in_array($expense->account->key, ['taxes', 'sales_tax']) || $expense->account->parent?->key === 'taxes' ? 'tax' : 'expense'),
            'description' => $expense->title, 'reference' => $expense->reference ?: $expense->number, 'currency' => $expense->currency, 'project_id' => $expense->project_id, 'vendor_id' => $expense->vendor_id,
            'user_id' => $expense->user_id, 'expense_id' => $expense->id, 'fixed_asset_id' => $expense->asset?->id, 'fingerprint' => $terms, 'created_by' => auth()->id() ?? $expense->created_by,
        ], [[$expense->account, $cost, 0], ['team_advances', 0, $advance], [$expense->kind === 'team' ? 'team_payable' : 'payable', 0, $expense->payable]]);
    }

    public static function payExpense(Expense $expense, array $data): Payment
    {
        return DB::transaction(function () use ($expense, $data) {
            if ($again = self::repeated($data)) {
                return $again;
            }
            $account = self::moneyAccount($data['account_id']);
            $expense = Expense::lockForUpdate()->findOrFail($expense->id);
            if ($expense->state !== 'confirmed') {
                throw new \DomainException('Confirm this expense before paying it.');
            }
            if (self::c($data['amount']) > self::c($expense->balance)) {
                throw new \DomainException('Only '.self::show($expense->currency, $expense->balance).' is still open.');
            }
            $payment = self::savePayment('out', $data, $account, $expense->currency, ['expense_id' => $expense->id, 'project_id' => $expense->project_id]);
            Ledger::post(['vendor_id' => $expense->vendor_id, 'user_id' => $expense->user_id, 'expense_id' => $expense->id] + self::paymentEntry($payment, 'payment', 'Paid: '.$expense->title),
                [[$expense->kind === 'team' ? 'team_payable' : 'payable', $data['amount'], 0], ...self::moneyLines($payment, $account, false)]);
            self::refreshExpense($expense);

            return $payment;
        });
    }

    private static function refreshExpense(Expense $expense): void
    {
        $expense->paid = Payment::where('expense_id', $expense->id)->whereNull('voided_at')->sum('amount');
        $expense->save();
    }

    /** Cancels a payment, an expense, a note or a stand-alone ledger entry. Everything stays visible with its reversal. */
    public static function void(Model $record, string $reason, float $final = 0): void
    {
        DB::transaction(function () use ($record, $reason, $final) {
            if ($record instanceof InvoiceAdjustment) {
                self::voidNote($record, $reason);
            } elseif ($record instanceof Payment) {
                self::voidPayment($record, $reason);
            } elseif ($record instanceof Expense) {
                $record = Expense::lockForUpdate()->findOrFail($record->id);
                if ($record->locked) {
                    throw new \DomainException($record->locked);
                }
                $record->update(['state' => 'void', 'repeat_every' => null]);
            } elseif ($record instanceof Engagement) {
                Outsourcing::cancel($record, $reason, $final);
            } elseif ($record instanceof JournalEntry) {
                if ($record->is_linked) {
                    throw new \DomainException('This entry belongs to a payment, invoice or expense. Cancel it there.');
                }
                Ledger::reverse($record, $reason);
            }
        });
    }

    private static function voidPayment(Payment $payment, string $reason): void
    {
        $payment = Payment::lockForUpdate()->findOrFail($payment->id);
        if ($payment->voided_at) {
            throw new \DomainException('This payment was already cancelled.');
        }
        if (Payment::where('refund_of', $payment->id)->whereNull('voided_at')->exists()) {
            throw new \DomainException('Money from this payment was refunded. Cancel the refund first.');
        }
        $docs = $payment->allocations()->whereNull('removed_at')->get()->map(fn ($a) => [self::lockInvoice($a->document_id), $a]);
        foreach ($docs as [$doc, $allocation]) {
            if ($payment->kind === 'receipt' && self::c($doc->received) < self::c($allocation->amount)) {
                throw new \DomainException('Money on '.$doc->number.' was refunded. Cancel the refund first.');
            }
            if ($payment->kind === 'refund' && self::c($doc->balance) < self::c($allocation->amount)) {
                throw new \DomainException($doc->number.' has been paid again since this refund.');
            }
        }
        $payment->update(['voided_at' => now(), 'void_reason' => $reason]);
        JournalEntry::live()->where('payment_id', $payment->id)->get()->each(fn ($entry) => Ledger::reverse($entry, $reason));
        $docs->each(fn ($pair) => self::refreshInvoice($pair[0]));
        if ($payment->expense) {
            self::refreshExpense($payment->expense);
        }
    }

    /* ── Shared parts of a payment ── */

    /** The same form sent twice gives the first payment back instead of a second one. */
    private static function repeated(array $data): ?Payment
    {
        return empty($data['request_key']) ? null : Payment::where('request_key', $data['request_key'])->first();
    }

    private static function moneyAccount(int $id): LedgerAccount
    {
        $account = LedgerAccount::money()->findOrFail($id);
        if (! $account->is_active) {
            throw new \DomainException($account->name.' is closed.');
        }

        return $account;
    }

    private static function savePayment(string $kind, array $data, LedgerAccount $account, string $currency, array $links): Payment
    {
        $same = $account->currency === $currency;
        if (! $same && self::c($data['account_amount'] ?? 0) <= 0) {
            throw new \DomainException($account->name.' is in '.$account->currency.'. Enter how much '.$account->currency.' moved in that account.');
        }

        return Payment::create($links + [
            'kind' => $kind, 'request_key' => $data['request_key'] ?? null, 'account_id' => $account->id, 'currency' => $currency, 'amount' => $data['amount'],
            'account_amount' => $same ? $data['amount'] : $data['account_amount'], 'date' => $data['date'], 'method' => $data['method'] ?? 'bank',
            'reference' => $data['reference'] ?? null, 'notes' => $data['notes'] ?? null, 'created_by' => $data['by'] ?? auth()->id(),
        ]);
    }

    /** The bank side of a payment. A different currency goes through the exchange account, so each currency balances by itself. */
    private static function moneyLines(Payment $payment, LedgerAccount $account, bool $in): array
    {
        $line = fn ($to, $amount, $debit, $currency) => $debit ? [$to, $amount, 0, $currency] : [$to, 0, $amount, $currency];
        if ($account->currency === $payment->currency) {
            return [$line($account, $payment->amount, $in, $payment->currency)];
        }

        return [
            $line('exchange', $payment->amount, $in, $payment->currency),
            $line('exchange', $payment->account_amount, ! $in, $account->currency),
            $line($account, $payment->account_amount, $in, $account->currency),
        ];
    }

    private static function paymentEntry(Payment $payment, string $type, string $description, ?int $document = null, $date = null): array
    {
        return [
            'date' => $date ?? $payment->date, 'type' => $type, 'description' => $description, 'currency' => $payment->currency, 'method' => $payment->method, 'reference' => $payment->reference ?: $payment->number,
            'notes' => $payment->notes, 'client_id' => $payment->client_id, 'project_id' => $payment->project_id, 'payment_id' => $payment->id, 'document_id' => $document, 'created_by' => $payment->created_by,
        ];
    }

    /* ── Accounts ── */

    public static function transfer(array $data): JournalEntry
    {
        [$from, $to] = [self::moneyAccount($data['from']), self::moneyAccount($data['to'])];
        $same = $from->currency === $to->currency;
        $arrives = $same ? $data['amount'] : ($data['arrives'] ?? 0);
        if ($from->is($to) || self::c($arrives) <= 0) {
            throw new \DomainException($from->is($to) ? 'Choose two different accounts.' : 'Enter how much '.$to->currency.' arrives.');
        }
        $fee = $data['fee'] ?? 0;
        $lines = [[$from, 0, (self::c($data['amount']) + self::c($fee)) / 100], ['bank_charges', $fee, 0]];
        $lines = array_merge($lines, $same ? [[$to, $arrives, 0]] : [['exchange', $data['amount'], 0], ['exchange', 0, $arrives, $to->currency], [$to, $arrives, 0, $to->currency]]);

        return Ledger::post(['date' => $data['date'], 'type' => 'transfer', 'description' => 'Transfer from '.$from->name.' to '.$to->name, 'currency' => $from->currency, 'method' => $data['method'] ?? 'bank',
            'reference' => $data['reference'] ?? null, 'notes' => $data['notes'] ?? null, 'event_key' => ! empty($data['request_key']) ? 'transfer:'.$data['request_key'] : null], $lines);
    }

    /** Income without an invoice, an owner deposit or withdrawal, or any other correction. */
    public static function journal(array $data): JournalEntry
    {
        $lines = array_map(fn ($l) => [LedgerAccount::findOrFail($l['account_id']), $l['debit'] ?? 0, $l['credit'] ?? 0], $data['lines']);
        foreach ($lines as [$account]) {
            if ($account->kind && $account->currency !== $data['currency']) {
                throw new \DomainException($account->name.' is in '.$account->currency.', not '.$data['currency'].'.');
            }
        }
        $sum = fn ($i) => array_sum(array_map(fn ($l) => self::c($l[$i]), $lines));
        if (! $sum(1) || $sum(1) !== $sum(2)) {
            throw new \DomainException('Debits and credits must be equal and above zero.');
        }

        return Ledger::post(['event_key' => ! empty($data['request_key']) ? 'journal:'.$data['request_key'] : null, 'created_by' => $data['by'] ?? auth()->id()] + $data, $lines);
    }

    public static function syncOpening(LedgerAccount $account): void
    {
        $live = JournalEntry::live()->where('type', 'opening')->whereNull('fixed_asset_id')->whereHas('lines', fn ($q) => $q->where('account_id', $account->id))->first();
        $terms = sha1(self::c($account->opening_balance).'|'.$account->opening_date?->toDateString());
        $wanted = self::c($account->opening_balance) !== 0;
        if ($wanted ? $live?->fingerprint === $terms : ! $live) {
            return;
        }
        if ($live) {
            Ledger::reverse($live, 'The opening balance was changed');
        }
        if ($wanted) {
            $amount = abs((float) $account->opening_balance);
            $over = $account->opening_balance > 0;
            Ledger::post(['date' => $account->opening_date ?? today(), 'type' => 'opening', 'description' => 'Opening balance of '.$account->name, 'currency' => $account->currency, 'fingerprint' => $terms],
                [[$account, $over ? $amount : 0, $over ? 0 : $amount], ['opening', $over ? 0 : $amount, $over ? $amount : 0]]);
        }
    }

    /* ── Fixed assets ── */

    public static function addAsset(array $data): FixedAsset
    {
        return DB::transaction(function () use ($data) {
            $asset = FixedAsset::create(array_diff_key($data, ['how' => 1, 'vendor_id' => 1]) + ['created_by' => auth()->id()]);
            if ($data['how'] === 'purchase') {
                $expense = new Expense(['title' => 'Purchase of '.$asset->name, 'account_id' => Ledger::account('fixed_assets')->id, 'currency' => $asset->currency, 'amount' => $asset->price, 'date' => $asset->purchased_on, 'due_date' => $asset->purchased_on, 'vendor_id' => $data['vendor_id'] ?? null]);
                $expense->setRelation('asset', $asset);
                $expense->save();
                $asset->update(['expense_id' => $expense->id]);
            } else {
                Ledger::post(['date' => $asset->purchased_on, 'type' => 'opening', 'description' => 'Asset already owned: '.$asset->name, 'currency' => $asset->currency, 'fixed_asset_id' => $asset->id], [['fixed_assets', $asset->price, 0], ['opening', 0, $asset->price]]);
            }
            self::depreciate($asset);

            return $asset;
        });
    }

    /** Straight-line depreciation for every full month that has passed. Safe to run any number of times. */
    public static function depreciate(FixedAsset $asset): void
    {
        if (! $asset->life_months) {
            return;
        }
        $total = self::c($asset->price) - self::c($asset->salvage);
        $each = intdiv($total, $asset->life_months);
        for ($n = 1; $n <= $asset->life_months; $n++) {
            $date = $asset->purchased_on->copy()->startOfMonth()->addMonthsNoOverflow($n - 1)->endOfMonth()->startOfDay();
            if ($date->gte(today()) || ($asset->disposed_on && $date->gt($asset->disposed_on))) {
                break;
            }
            $key = "depreciation:$asset->id:".$date->format('Y-m');
            $amount = ($n === $asset->life_months ? $total - $each * ($n - 1) : $each) / 100;
            if ($amount > 0 && ! JournalEntry::where('event_key', $key)->exists()) {
                Ledger::post(['date' => $date, 'type' => 'depreciation', 'description' => 'Depreciation of '.$asset->name, 'currency' => $asset->currency, 'fixed_asset_id' => $asset->id, 'event_key' => $key, 'created_by' => auth()->id() ?? $asset->created_by], [['depreciation', $amount, 0], ['depreciation_total', 0, $amount]]);
            }
        }
    }

    public static function disposeAsset(FixedAsset $asset, array $data): void
    {
        DB::transaction(function () use ($asset, $data) {
            $asset = FixedAsset::lockForUpdate()->findOrFail($asset->id);
            if ($asset->disposed_on) {
                throw new \DomainException('This asset was already sold or retired.');
            }
            $asset->disposed_on = $data['date'];
            self::depreciate($asset);
            $worn = $asset->depreciated;
            $got = self::c($data['amount'] ?? 0);
            $account = $got ? self::moneyAccount($data['account_id']) : null;
            if ($account && $account->currency !== $asset->currency) {
                throw new \DomainException('Choose an account in '.$asset->currency.'.');
            }
            $result = $got + self::c($worn) - self::c($asset->price);
            Ledger::post(['date' => $data['date'], 'type' => 'adjustment', 'description' => ($got ? 'Sale of ' : 'Retired: ').$asset->name, 'notes' => $data['notes'] ?? null, 'currency' => $asset->currency, 'fixed_asset_id' => $asset->id],
                [['depreciation_total', $worn, 0], ['fixed_assets', 0, $asset->price], ...($account ? [[$account, $got / 100, 0]] : []), ['asset_loss', max(0, -$result) / 100, 0], ['asset_gain', 0, max(0, $result) / 100]]);
            $asset->save();
        });
    }

    /** For an asset entered by mistake. */
    public static function removeAsset(FixedAsset $asset, string $reason): void
    {
        DB::transaction(function () use ($asset, $reason) {
            if ($expense = $asset->expense) {
                $asset->update(['expense_id' => null]);
                $expense->unsetRelation('asset')->update(['state' => 'void']);
            }
            JournalEntry::live()->where('fixed_asset_id', $asset->id)->get()->each(fn ($e) => Ledger::reverse($e, $reason));
            $asset->update(['disposed_on' => $asset->purchased_on, 'notes' => trim('Removed: '.$reason."\n".$asset->notes), 'life_months' => null]);
        });
    }

    /* ── Repeating work ── */

    public static function step(Carbon $from, string $every, int $times): Carbon
    {
        return $every === 'weekly' ? $from->copy()->addWeeks($times) : $from->copy()->addMonthsNoOverflow($times * ['monthly' => 1, 'quarterly' => 3, 'half' => 6, 'yearly' => 12][$every]);
    }

    /** Creates the bills that have come due since the last run. */
    public static function repeatExpenses(): int
    {
        $made = 0;
        foreach (Expense::whereNotNull('repeat_every')->whereNull('series_id')->where('state', 'confirmed')->get() as $first) {
            $end = $first->repeat_until && $first->repeat_until->lt(today()) ? $first->repeat_until : today();
            for ($n = 1; ($date = self::step($first->date, $first->repeat_every, $n))->lte($end); $n++) {
                // Counted from the first date each time, so the 31st does not slip to the 28th for good
                $made += (int) BusinessEvent::once("expense:$first->id:".$date->toDateString(), function () use ($first, $date, $n) {
                    $copy = $first->replicate(['paid', 'repeat_every', 'repeat_until', 'reference', 'deduction', 'deduction_type']);
                    $copy->fill(['date' => $date, 'due_date' => $first->due_date ? self::step($first->due_date, $first->repeat_every, $n) : $date]);
                    $copy->series_id = $first->id;
                    $copy->created_by = $first->created_by;
                    $copy->save();
                });
            }
        }

        return $made;
    }

    public static function daily(): void
    {
        Audit::$system = true;
        try {
            self::repeatExpenses();
            FixedAsset::whereNotNull('life_months')->whereNull('disposed_on')->get()->each(fn ($asset) => DB::transaction(fn () => self::depreciate($asset)));
            Maintenance::daily();
        } finally {
            Audit::$system = false;
        }
    }

    /** Catches up when a finance or services page opens, so nothing is missed while the server has no scheduled job. */
    public static function catchUp(bool $throw = false): void
    {
        if (Cache::add('finance-daily:'.today()->toDateString(), 1, now()->addDay())) {
            try {
                self::daily();
            } catch (\Throwable $e) {
                Cache::forget('finance-daily:'.today()->toDateString());
                if ($throw) {
                    throw $e;
                }
                report($e);
            }
        }
    }

    /* ── Called by Approvals once an action may go ahead ── */

    public static function perform(string $action, Model $subject, array $payload): void
    {
        match ($action) {
            'void'    => self::void($subject, $payload['reason'], (float) ($payload['final'] ?? 0)),
            'payout'  => self::payExpense($subject, $payload),
            'refund'  => self::refund($subject, $payload),
            'note'    => self::adjustInvoice($subject, $payload),
            'journal' => self::journal($payload),
        };
    }

    /** Clients and projects with money, contracts, renewals or outsourced work on them cannot be deleted. */
    public static function guardDelete(Client|\App\Models\Project $record): void
    {
        $column = $record instanceof Client ? 'client_id' : 'project_id';
        if (JournalEntry::where($column, $record->id)->exists() || ($column === 'project_id' && Expense::where($column, $record->id)->exists())) {
            throw new \DomainException($record->name.' has financial records, so it cannot be deleted.');
        }
        $linked = ['a maintenance contract' => \App\Models\Contract::class, 'a renewal' => \App\Models\Renewal::class] + ($column === 'project_id' ? ['outsourced work' => Engagement::class, 'a bug report' => \App\Models\Bug::class, 'a release' => \App\Models\Release::class] : []);
        foreach ($linked as $what => $model) {
            if ($model::where($column, $record->id)->exists()) {
                throw new \DomainException($record->name.' has '.$what.', so it cannot be deleted.');
            }
        }
    }
}
