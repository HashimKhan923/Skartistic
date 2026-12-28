<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;

/** Agencies, freelancers, suppliers and other outside parties the company pays. */
class Vendor extends Model
{
    use LogsActivity;

    protected $fillable = ['name', 'business_name', 'type', 'contact_person', 'email', 'phone', 'address', 'services', 'agreement', 'status', 'notes'];

    protected $attributes = ['type' => 'vendor', 'status' => 'active'];

    protected static function booted(): void
    {
        static::creating(fn ($vendor) => $vendor->created_by ??= auth()->id());
        static::deleting(fn ($vendor) => $vendor->expenses()->exists() || JournalEntry::where('vendor_id', $vendor->id)->exists() ? throw new \DomainException($vendor->name.' has expenses, so it cannot be deleted. Set it to inactive instead.') : null);
    }

    public function expenses()
    {
        return $this->hasMany(Expense::class);
    }

    public function activityUrl(): string
    {
        return route('admin.finance.vendors.edit', $this->id, false);
    }
}
