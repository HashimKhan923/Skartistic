<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One billing period of a contract. Whether it is paid comes from its invoice. */
class ContractPeriod extends Model
{
    protected $fillable = ['contract_id', 'starts_on', 'ends_on', 'due_on', 'amount', 'document_id', 'skipped'];

    protected $casts = ['starts_on' => 'date', 'ends_on' => 'date', 'due_on' => 'date', 'amount' => 'decimal:2'];

    public function contract()
    {
        return $this->belongsTo(Contract::class);
    }

    public function document()
    {
        return $this->belongsTo(Document::class);
    }

    public function getLabelAttribute(): string
    {
        return $this->starts_on->eq($this->ends_on) ? $this->starts_on->format('j M Y') : $this->starts_on->format('j M Y').' to '.$this->ends_on->format('j M Y');
    }

    /** @return array{0: string, 1: string} */
    public function getStateAttribute(): array
    {
        $doc = $this->document;

        return match (true) {
            (bool) $this->skipped          => ['Not billed', 'badge-yellow'],
            ! $doc                         => $this->starts_on->lte(today()) ? ['Not invoiced', 'badge-warn'] : ['Scheduled', 'badge-yellow'],
            $doc->status === 'draft'       => ['Draft invoice', 'badge-warn'],
            $doc->status === 'paid'        => ['Paid', 'badge-ok'],
            $doc->is_overdue               => ['Overdue', 'badge-red'],
            $doc->status === 'partial'     => ['Partly paid', 'badge-purple'],
            default                        => ['Awaiting payment', 'badge-warn'],
        };
    }
}
