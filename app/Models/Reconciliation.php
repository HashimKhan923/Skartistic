<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Reconciliation extends Model
{
    protected $fillable = ['account_id', 'statement_date', 'statement_balance', 'notes', 'created_by'];

    protected $casts = ['statement_date' => 'date', 'statement_balance' => 'decimal:2'];

    public function account()
    {
        return $this->belongsTo(LedgerAccount::class, 'account_id');
    }

    public function lines()
    {
        return $this->hasMany(JournalLine::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
