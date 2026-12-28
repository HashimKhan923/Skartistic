<?php

namespace App\Models;

use App\Models\Concerns\HasFiles;
use App\Models\Concerns\LogsActivity;
use App\Models\Concerns\RecordAccess;
use App\Support\Maintenance;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A maintenance agreement with a client. Each billing period is its own record with its own invoice. */
class Contract extends Model
{
    use HasFiles, LogsActivity, RecordAccess;

    protected $fillable = ['title', 'client_id', 'project_id', 'website', 'scope', 'currency', 'amount', 'tax', 'every', 'unit', 'start_date', 'end_date', 'bill_from', 'due_days', 'lead_days', 'invoicing', 'status', 'notes'];

    protected $attributes = ['currency' => 'PKR', 'tax' => 0, 'every' => 1, 'unit' => 'month', 'due_days' => 7, 'lead_days' => 0, 'invoicing' => 'draft', 'status' => 'active'];

    protected $casts = ['start_date' => 'date', 'end_date' => 'date', 'bill_from' => 'date', 'anchor' => 'date', 'paused_on' => 'date', 'amount' => 'decimal:2', 'tax' => 'decimal:2'];

    protected static function booted(): void
    {
        static::creating(function ($c): void {
            $c->anchor ??= $c->start_date;
        });
        static::deleting(fn ($c) => $c->periods()->whereNotNull('document_id')->exists() ? throw new \DomainException($c->title.' has invoices, so it cannot be deleted. End it instead.') : null);
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function periods()
    {
        return $this->hasMany(ContractPeriod::class)->orderBy('starts_on');
    }

    protected function assignedTo(Builder $query, User $user): void
    {
        $query->whereIn('client_id', $user->grantedRecords('client'))->orWhereIn('project_id', $user->grantedRecords('project'))->orWhereHas('project.members', fn ($q) => $q->whereKey($user->id));
    }

    public function getCycleAttribute(): string
    {
        return Maintenance::cycle($this->every, $this->unit);
    }

    /** Periods that still have to be paid, oldest first. */
    public function getUnpaidAttribute()
    {
        return $this->periods->filter(fn ($p) => ! $p->skipped && $p->document?->status !== 'paid')->values();
    }

    /** @return array{0: string, 1: string} */
    public function getPaymentAttribute(): array
    {
        $states = $this->periods->map(fn ($p) => $p->state[0]);

        return match (true) {
            $states->contains('Overdue')                                      => ['Payment overdue', 'badge-red'],
            $states->contains('Not invoiced') || $states->contains('Draft invoice') => ['Invoice to send', 'badge-warn'],
            $this->periods->contains(fn ($p) => in_array($p->document?->status, Document::OPEN)) => ['Awaiting payment', 'badge-warn'],
            $states->contains('Paid')                                         => ['Up to date', 'badge-ok'],
            default                                                           => ['Nothing due yet', 'badge-yellow'],
        };
    }

    /** @return array{0: string, 1: string} */
    public function getBadgeAttribute(): array
    {
        return [config('work.contract_statuses')[$this->status], ['active' => 'badge-ok', 'paused' => 'badge-warn', 'ended' => 'badge-red'][$this->status] ?? 'badge-yellow'];
    }

    protected function activitySubject(): string
    {
        return 'maintenance contract';
    }

    public function activityUrl(): string
    {
        return route('admin.contracts.show', $this->id, false);
    }
}
