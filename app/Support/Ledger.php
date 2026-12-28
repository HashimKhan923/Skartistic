<?php

namespace App\Support;

use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use Illuminate\Support\Facades\DB;

/** The only place that writes to the ledger. Entries always balance, per currency, and are never edited. */
class Ledger
{
    private const ENTRY = ['type', 'description', 'method', 'reference', 'notes', 'client_id', 'project_id', 'vendor_id', 'user_id', 'document_id', 'expense_id', 'payment_id', 'fixed_asset_id', 'fingerprint'];

    /** Amounts are compared in whole cents, so rounding can never unbalance an entry. */
    public static function cents(mixed $amount): int
    {
        return (int) round((float) $amount * 100);
    }

    /**
     * @param  array<int, array{0: LedgerAccount|string, 1: mixed, 2: mixed, 3?: string}>  $lines  account (or its key), debit, credit, currency when it differs
     */
    public static function post(array $entry, array $lines): JournalEntry
    {
        $rows = $totals = [];
        foreach ($lines as $line) {
            [$account, $debit, $credit] = $line;
            [$debit, $credit] = [self::cents($debit), self::cents($credit)];
            if ($debit < 0 || $credit < 0 || ($debit && $credit)) {
                throw new \LogicException('A ledger line is either a debit or a credit, and never negative.');
            }
            if (! $debit && ! $credit) {
                continue;
            }
            $currency = $line[3] ?? $entry['currency'];
            $rows[] = ['account_id' => self::account($account)->id, 'currency' => $currency, 'debit' => $debit / 100, 'credit' => $credit / 100];
            $totals[$currency] = ($totals[$currency] ?? 0) + $debit - $credit;
        }
        if (! $rows || array_filter($totals)) {
            throw new \LogicException('Debits and credits do not match.');
        }

        return DB::transaction(function () use ($entry, $rows) {
            $record = JournalEntry::create(array_intersect_key($entry, array_flip([...self::ENTRY, 'date', 'event_key', 'reverses_id', 'created_by'])) + ['created_by' => auth()->id()]);
            $record->lines()->createMany($rows);

            return $record;
        });
    }

    /** Undoes an entry with a mirrored one on the same date, so every report for that period corrects itself. */
    public static function reverse(JournalEntry $entry, string $reason): JournalEntry
    {
        return DB::transaction(function () use ($entry, $reason) {
            JournalEntry::whereKey($entry->id)->lockForUpdate()->first();
            if ($entry->reverses_id || $entry->reversal()->exists()) {
                throw new \DomainException('This transaction was already reversed.');
            }
            if ($entry->lines()->whereNotNull('reconciliation_id')->exists()) {
                throw new \DomainException($entry->number.' is part of a finished reconciliation. Undo that reconciliation first.');
            }

            $entry->load('lines.account'); // what is stored, not what someone changed in memory

            return self::post(
                ['date' => $entry->date, 'description' => 'Reversal of '.$entry->number.': '.\Illuminate\Support\Str::limit($entry->description, 180), 'notes' => $reason, 'reverses_id' => $entry->id, 'fingerprint' => null, 'currency' => '']
                    + $entry->only(self::ENTRY),
                $entry->lines->map(fn ($l) => [$l->account, $l->credit, $l->debit, $l->currency])->all()
            );
        });
    }

    public static function account(LedgerAccount|string $account): LedgerAccount
    {
        return $account instanceof LedgerAccount ? $account : LedgerAccount::where('key', $account)->firstOrFail();
    }

    /** Debits minus credits on the accounts of a query, as a plain number. */
    public static function net(callable $filter): float
    {
        $query = DB::table('journal_lines as l')->join('journal_entries as e', 'e.id', '=', 'l.entry_id')->join('ledger_accounts as a', 'a.id', '=', 'l.account_id');
        $filter($query);

        return round((float) $query->sum(DB::raw('l.debit - l.credit')), 2);
    }
}
