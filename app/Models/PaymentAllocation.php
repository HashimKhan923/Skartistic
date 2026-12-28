<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentAllocation extends Model
{
    protected $fillable = ['document_id', 'amount', 'removed_at'];

    protected $casts = ['amount' => 'decimal:2', 'removed_at' => 'datetime'];

    public function payment()
    {
        return $this->belongsTo(Payment::class);
    }

    public function document()
    {
        return $this->belongsTo(Document::class);
    }

    public function scopeActive($query)
    {
        return $query->whereNull('payment_allocations.removed_at')->whereHas('payment', fn ($q) => $q->whereNull('voided_at'));
    }
}
