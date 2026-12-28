<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Budget extends Model
{
    protected $fillable = ['month', 'account_id', 'project_id', 'currency', 'amount'];

    protected $casts = ['month' => 'date', 'amount' => 'decimal:2'];

    protected static function booted(): void
    {
        static::creating(fn ($budget) => $budget->created_by ??= auth()->id());
    }

    public function account()
    {
        return $this->belongsTo(LedgerAccount::class, 'account_id');
    }

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    /** Actual spending from the ledger for the same month, category (with its subcategories) and project. */
    public function getSpentAttribute(): float
    {
        return $this->spentCache ??= \App\Support\Ledger::net(function ($q) {
            $q->where('a.group', 'expense')->where('l.currency', $this->currency)
                ->when($this->month, fn ($w) => $w->whereDate('e.date', '>=', $this->month->copy()->startOfMonth())->whereDate('e.date', '<=', $this->month->copy()->endOfMonth()))
                ->when($this->account_id, fn ($w) => $w->where(fn ($c) => $c->where('a.id', $this->account_id)->orWhere('a.parent_id', $this->account_id)))
                ->when($this->project_id, fn ($w) => $w->where('e.project_id', $this->project_id));
        });
    }

    private ?float $spentCache = null;

    public function getLabelAttribute(): string
    {
        return collect([$this->account?->label ?? 'All spending', $this->project?->name])->filter()->implode(' for ');
    }
}
