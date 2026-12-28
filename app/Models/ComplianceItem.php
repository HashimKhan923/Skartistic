<?php

namespace App\Models;

use App\Models\Concerns\HasFiles;
use App\Models\Concerns\LogsActivity;
use App\Support\BusinessEvent;
use App\Support\Finance;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** A filing, tax, agreement, licence or company record, with or without a deadline. */
class ComplianceItem extends Model
{
    use HasFiles, LogsActivity;

    protected $fillable = ['title', 'category', 'authority', 'reference', 'period', 'due_date', 'status', 'repeat_every', 'currency', 'amount', 'responsible_id', 'client_id', 'vendor_id', 'notes'];

    protected $attributes = ['status' => 'upcoming', 'currency' => 'PKR'];

    protected $casts = ['due_date' => 'date', 'completed_at' => 'datetime', 'amount' => 'decimal:2'];

    protected static function booted(): void
    {
        static::creating(fn ($item) => $item->created_by ??= auth()->id());
        static::saving(fn ($item) => $item->completed_at = $item->status === 'completed' ? ($item->completed_at ?? now()) : null);
        // Finishing a repeating item opens the next one, once
        static::saved(function (ComplianceItem $item) {
            if ($item->status === 'completed' && $item->repeat_every && $item->due_date) {
                BusinessEvent::once("compliance:$item->id:next", function () use ($item) {
                    $next = $item->replicate(['completed_at', 'previous_id', 'created_by', 'period', 'amount']);
                    $next->fill(['status' => 'upcoming', 'due_date' => Finance::step($item->due_date, $item->repeat_every, 1)]);
                    $next->previous_id = $item->id;
                    $next->save();
                });
            }
        });
        static::deleting(fn ($item) => $item->expenses()->exists() ? throw new \DomainException('Costs are linked to this record, so it cannot be deleted.') : null);
    }

    public function save(array $options = [])
    {
        return DB::transaction(fn () => parent::save($options));
    }

    public function responsible()
    {
        return $this->belongsTo(User::class, 'responsible_id');
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }

    public function expenses()
    {
        return $this->hasMany(Expense::class);
    }

    public function isVisibleTo(?User $user): bool
    {
        return (bool) $user?->allowed('compliance.view');
    }

    public function accessSection(): string
    {
        return 'compliance';
    }

    public function getIsOverdueAttribute(): bool
    {
        return $this->status !== 'completed' && $this->due_date?->lt(today());
    }

    /** @return array{0: string, 1: string} */
    public function getBadgeAttribute(): array
    {
        return $this->is_overdue ? ['Overdue', 'badge-red'] : [config('finance.compliance.statuses')[$this->status], ['completed' => 'badge-ok', 'missing_documents' => 'badge-red', 'awaiting_review' => 'badge-purple'][$this->status] ?? 'badge-warn'];
    }

    public function activityUrl(): string
    {
        return route('admin.finance.compliance.show', $this->id, false);
    }
}
