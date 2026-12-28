<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Money that moved: a receipt or refund with a client, or a payment out for an expense. Change it only through App\Support\Finance. */
class Payment extends Model
{
    protected $guarded = [];

    protected $casts = ['date' => 'date', 'voided_at' => 'datetime', 'amount' => 'decimal:2', 'withheld' => 'decimal:2', 'account_amount' => 'decimal:2'];

    protected static function booted(): void
    {
        static::deleting(fn () => throw new \LogicException('Payments are cancelled, not deleted.'));
    }

    public function account()
    {
        return $this->belongsTo(LedgerAccount::class, 'account_id');
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function expense()
    {
        return $this->belongsTo(Expense::class);
    }

    public function allocations()
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    public function refunds()
    {
        return $this->hasMany(self::class, 'refund_of');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getNumberAttribute(): string
    {
        return ['receipt' => 'RCP', 'refund' => 'RFD', 'out' => 'PAY'][$this->kind].'-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    /** The part of a receipt not used on an invoice and not refunded. */
    public function getAvailableAttribute(): float
    {
        if ($this->kind !== 'receipt' || $this->voided_at) {
            return 0;
        }

        return round($this->amount + $this->withheld - $this->allocations->whereNull('removed_at')->sum('amount') - $this->refunds->whereNull('voided_at')->sum('amount'), 2);
    }
}
