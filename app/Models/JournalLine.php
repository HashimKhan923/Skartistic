<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class JournalLine extends Model
{
    public $timestamps = false;

    protected $fillable = ['account_id', 'currency', 'debit', 'credit'];

    protected $casts = ['debit' => 'decimal:2', 'credit' => 'decimal:2'];

    protected static function booted(): void
    {
        // Ticking a line off against a bank statement is the only thing that may change
        static::updating(fn ($line) => array_diff(array_keys($line->getDirty()), ['reconciliation_id']) ? throw new \LogicException('Ledger lines cannot be changed.') : null);
        static::deleting(fn () => throw new \LogicException('Ledger lines cannot be deleted.'));
    }

    public function entry()
    {
        return $this->belongsTo(JournalEntry::class, 'entry_id');
    }

    public function account()
    {
        return $this->belongsTo(LedgerAccount::class, 'account_id');
    }
}
