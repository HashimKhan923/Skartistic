<?php

namespace App\Models;

use App\Support\Ledger;
use Illuminate\Database\Eloquent\Model;

class FixedAsset extends Model
{
    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected $attributes = ['salvage' => 0, 'condition' => 'good', 'currency' => 'PKR'];

    protected $casts = ['purchased_on' => 'date', 'warranty_until' => 'date', 'disposed_on' => 'date', 'price' => 'decimal:2', 'salvage' => 'decimal:2'];

    public function expense()
    {
        return $this->belongsTo(Expense::class);
    }

    public function holder()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function logs()
    {
        return $this->hasMany(AssetLog::class)->latest('date')->latest('id');
    }

    public function getDepreciatedAttribute(): float
    {
        return $this->depreciatedCache ??= -Ledger::net(fn ($q) => $q->where('a.key', 'depreciation_total')->where('e.fixed_asset_id', $this->id)->where('e.type', 'depreciation'));
    }

    private ?float $depreciatedCache = null;

    public function getValueAttribute(): float
    {
        return $this->disposed_on ? 0 : round($this->price - $this->depreciated, 2);
    }
}
