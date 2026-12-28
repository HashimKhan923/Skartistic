<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One balanced transaction. Written once: a mistake is corrected with a reversal, which points back here. */
class JournalEntry extends Model
{
    protected $guarded = [];

    protected $casts = ['date' => 'date'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Ledger entries cannot be changed. Reverse the entry instead.'));
        static::deleting(fn () => throw new \LogicException('Ledger entries cannot be deleted. Reverse the entry instead.'));
    }

    public function lines()
    {
        return $this->hasMany(JournalLine::class, 'entry_id');
    }

    public function reversal()
    {
        return $this->hasOne(self::class, 'reverses_id');
    }

    public function reverses()
    {
        return $this->belongsTo(self::class, 'reverses_id');
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function document()
    {
        return $this->belongsTo(Document::class);
    }

    public function expense()
    {
        return $this->belongsTo(Expense::class);
    }

    public function payment()
    {
        return $this->belongsTo(Payment::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Still counts: neither a reversal nor reversed. */
    public function scopeLive($query)
    {
        return $query->whereNull('reverses_id')->whereDoesntHave('reversal');
    }

    /** Pay is private: without the team payments permission these entries are left out. */
    public function scopeReadableBy($query, User $user)
    {
        return $user->allowed('teampay.view') ? $query : $query->whereNull($this->qualifyColumn('user_id'));
    }

    public function getNumberAttribute(): string
    {
        return 'TXN-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    /** Belongs to a record that has its own cancel button. */
    public function getIsLinkedAttribute(): bool
    {
        return $this->document_id || $this->expense_id || $this->payment_id || $this->fixed_asset_id || $this->type === 'opening';
    }
}
