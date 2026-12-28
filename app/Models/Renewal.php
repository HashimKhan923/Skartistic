<?php

namespace App\Models;

use App\Models\Concerns\HasFiles;
use App\Models\Concerns\LogsActivity;
use App\Models\Concerns\RecordAccess;
use App\Support\Maintenance;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A domain, hosting plan or similar service that runs out. It is only renewed when someone confirms it. */
class Renewal extends Model
{
    use HasFiles, LogsActivity, RecordAccess;

    protected $fillable = ['name', 'type', 'client_id', 'project_id', 'vendor_id', 'expires_on', 'every', 'unit', 'currency', 'cost', 'paid_by', 'auto_renew', 'reminders', 'status', 'notes'];

    protected $attributes = ['type' => 'domain', 'every' => 1, 'unit' => 'year', 'currency' => 'PKR', 'paid_by' => 'company', 'auto_renew' => false, 'status' => 'active'];

    protected $casts = ['expires_on' => 'date', 'cost' => 'decimal:2', 'auto_renew' => 'boolean', 'reminders' => 'array'];

    protected static function booted(): void
    {
        static::deleting(fn ($r) => $r->records()->exists() ? throw new \DomainException($r->name.' has a renewal history, so it cannot be deleted. Mark it as cancelled instead.') : null);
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

    public function records()
    {
        return $this->hasMany(RenewalRecord::class)->latest('from_date');
    }

    public function latest()
    {
        return $this->hasOne(RenewalRecord::class)->latestOfMany('from_date');
    }

    protected function assignedTo(Builder $query, User $user): void
    {
        $query->whereIn('client_id', $user->grantedRecords('client'))->orWhereIn('project_id', $user->grantedRecords('project'))->orWhereHas('project.members', fn ($q) => $q->whereKey($user->id));
    }

    public function getCycleAttribute(): string
    {
        return Maintenance::cycle($this->every, $this->unit);
    }

    /** Days until the date. Negative once it has passed. */
    public function getDaysAttribute(): int
    {
        return (int) today()->diffInDays($this->expires_on, false);
    }

    /** @return array<int, int> */
    public function getReminderDaysAttribute(): array
    {
        return $this->reminders ?? Maintenance::reminderDays();
    }

    /** The reminder that applies today, or null. A new date starts a new series, so the old one stops by itself. */
    public function getReminderAttribute(): ?string
    {
        if ($this->status !== 'active') {
            return null;
        }
        $days = $this->days;
        $steps = $this->reminder_days;
        if ($days < 0) {
            return in_array(-1, $steps) ? 'late'.intdiv(-$days - 1, 7) : null;
        }
        $hit = array_filter($steps, fn ($d) => $d >= $days);

        return $hit ? 'd'.min($hit) : null;
    }

    public function getWhenAttribute(): string
    {
        return match (true) {
            $this->days === 0 => 'today', $this->days === 1 => 'tomorrow', $this->days > 1 => 'in '.$this->days.' days',
            $this->days === -1 => 'yesterday', default => abs($this->days).' days ago',
        };
    }

    /** @return array{0: string, 1: string} */
    public function getBadgeAttribute(): array
    {
        return match (true) {
            $this->status !== 'active' => ['Cancelled', 'badge-yellow'],
            $this->days < 0            => $this->auto_renew ? ['Check the renewal', 'badge-red'] : ['Expired', 'badge-red'],
            $this->days <= 30          => ['Due soon', 'badge-warn'],
            default                    => ['Active', 'badge-ok'],
        };
    }

    /** Payment of the latest renewal. @return array{0: string, 1: string} */
    public function getPaymentAttribute(): array
    {
        $bill = $this->latest?->expense;

        return match (true) {
            $this->paid_by === 'client' => ['Client pays', 'badge-yellow'],
            ! $this->latest             => ['Not renewed here yet', 'badge-yellow'],
            ! $bill                     => ['No cost recorded', 'badge-yellow'],
            default                     => $bill->status,
        };
    }

    public function activityUrl(): string
    {
        return route('admin.renewals.show', $this->id, false);
    }
}
