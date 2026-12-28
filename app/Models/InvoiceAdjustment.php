<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InvoiceAdjustment extends Model
{
    public const KINDS = ['credit' => 'Credit note', 'debit' => 'Debit note', 'write_off' => 'Write-off'];

    protected $guarded = [];

    protected $casts = ['date' => 'date', 'voided_at' => 'datetime', 'amount' => 'decimal:2'];

    public function document()
    {
        return $this->belongsTo(Document::class);
    }

    public function getNumberAttribute(): string
    {
        return ['credit' => 'CN', 'debit' => 'DN', 'write_off' => 'WO'][$this->kind].'-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }
}
