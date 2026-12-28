<?php

namespace App\Models;

use App\Support\Finance;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Bank and cash accounts (with a kind), system accounts (with a key), and income and expense categories. */
class LedgerAccount extends Model
{
    protected $fillable = ['name', 'group', 'kind', 'parent_id', 'currency', 'number', 'opening_balance', 'opening_date', 'notes', 'is_active'];

    protected $casts = ['opening_balance' => 'decimal:2', 'opening_date' => 'date', 'is_active' => 'boolean'];

    protected static function booted(): void
    {
        static::creating(fn ($account) => $account->created_by ??= auth()->id());
        static::saved(fn ($account) => $account->kind ? Finance::syncOpening($account) : null);
    }

    public function save(array $options = [])
    {
        return DB::transaction(fn () => parent::save($options));
    }

    public function parent()
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function lines()
    {
        return $this->hasMany(JournalLine::class, 'account_id');
    }

    public function scopeMoney($query)
    {
        return $query->whereNotNull('kind');
    }

    /** What an expense can be booked on: the expense categories, plus sales tax being paid to the authority. */
    public static function categories()
    {
        return static::with('parent')->where('is_active', true)->where(fn ($q) => $q->where('group', 'expense')->orWhere('key', 'sales_tax'))
            ->where(fn ($q) => $q->whereNull('key')->orWhereNotIn('key', config('finance.automatic')))->orderBy('id')->get()
            ->sortBy(fn ($a) => sprintf('%06d-%06d', $a->parent_id ?? $a->id, $a->parent_id ? $a->id : 0))->values();
    }

    public function getLabelAttribute(): string
    {
        return $this->parent ? $this->parent->name.' / '.$this->name : $this->name;
    }

    /** Adds `balance` in one query for a whole list. */
    public function scopeWithBalance($query, ?string $until = null)
    {
        return $query->addSelect(['balance' => JournalLine::selectRaw('coalesce(sum(debit - credit), 0)')->whereColumn('account_id', 'ledger_accounts.id')
            ->when($until, fn ($q) => $q->whereHas('entry', fn ($e) => $e->whereDate('date', '<=', $until)))]);
    }
}
