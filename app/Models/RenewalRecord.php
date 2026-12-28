<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RenewalRecord extends Model
{
    protected $fillable = ['renewal_id', 'from_date', 'to_date', 'renewed_on', 'currency', 'cost', 'confirmation', 'reference', 'expense_id', 'confirmed_by'];

    protected $casts = ['from_date' => 'date', 'to_date' => 'date', 'renewed_on' => 'date', 'cost' => 'decimal:2'];

    public function renewal()
    {
        return $this->belongsTo(Renewal::class);
    }

    public function expense()
    {
        return $this->belongsTo(Expense::class);
    }

    public function confirmer()
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }
}
