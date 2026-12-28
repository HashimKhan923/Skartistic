<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AssetLog extends Model
{
    protected $fillable = ['date', 'note', 'expense_id', 'created_by'];

    protected $casts = ['date' => 'date'];

    public function expense()
    {
        return $this->belongsTo(Expense::class);
    }
}
