<?php

namespace App\Models;

use App\Models\Concerns\HasFiles;
use App\Models\Concerns\LogsActivity;
use App\Support\Finance;
use App\Support\Ledger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** A cost, whether paid or still owed. Payments to the team are the same record with kind "team". */
class Expense extends Model
{
    use HasFiles, LogsActivity;

    public const STATES = ['draft' => 'Draft', 'confirmed' => 'Confirmed', 'void' => 'Cancelled'];

    protected $fillable = ['kind', 'state', 'title', 'account_id', 'vendor_id', 'user_id', 'project_id', 'compliance_item_id', 'pay_type', 'currency', 'amount', 'deduction', 'deduction_type', 'date', 'due_date', 'reference', 'description', 'repeat_every', 'repeat_until'];

    protected $attributes = ['kind' => 'expense', 'state' => 'confirmed', 'deduction' => 0, 'paid' => 0, 'currency' => 'PKR'];

    protected $casts = ['date' => 'date', 'due_date' => 'date', 'repeat_until' => 'date', 'amount' => 'decimal:2', 'deduction' => 'decimal:2', 'paid' => 'decimal:2'];

    protected static function booted(): void
    {
        static::creating(fn ($expense) => $expense->created_by ??= auth()->id());
        static::saving(function (Expense $e) {
            if ($e->getOriginal('state') === 'void' && $e->isDirty()) {
                throw new \DomainException('This expense was cancelled and cannot be changed.');
            }
            if (Ledger::cents($e->paid) > 0) {
                match (true) {
                    $e->state !== 'confirmed'     => throw new \DomainException('Cancel the payments on this expense first.'),
                    $e->isDirty('currency')       => throw new \DomainException('The currency cannot change after a payment.'),
                    Ledger::cents($e->balance) < 0 => throw new \DomainException('More than this amount was already paid. Cancel a payment first.'),
                    default                       => null,
                };
            }
        });
        static::saved(fn ($expense) => Finance::syncExpense($expense));
        static::deleting(fn ($e) => $e->state !== 'draft' || JournalEntry::where('expense_id', $e->id)->exists() ? throw new \DomainException('Only a draft that was never confirmed can be deleted. Cancel this expense instead.') : null);
    }

    public function save(array $options = [])
    {
        return DB::transaction(fn () => parent::save($options));
    }

    public function account()
    {
        return $this->belongsTo(LedgerAccount::class, 'account_id');
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function complianceItem()
    {
        return $this->belongsTo(ComplianceItem::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class)->latest('date')->latest('id');
    }

    public function asset()
    {
        return $this->hasOne(FixedAsset::class);
    }

    public function engagement()
    {
        return $this->belongsTo(Engagement::class);
    }

    /** Why this expense is changed somewhere else, or null. */
    public function getLockedAttribute(): ?string
    {
        return match (true) {
            (bool) $this->asset         => 'This is the purchase of an asset. Change it under Fixed assets.',
            (bool) $this->engagement_id => 'This is the cost of outsourced work. Change or cancel it under Outsourcing.',
            default                     => null,
        };
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Confirmed and not fully paid. */
    public function scopeOwed($query)
    {
        return $query->where('state', 'confirmed')->whereRaw('amount - deduction - paid > 0.004');
    }

    public function scopeReadableBy($query, User $user)
    {
        return $query->whereIn('kind', array_keys(array_filter(['expense' => $user->allowed('expenses.view'), 'team' => $user->allowed('teampay.view')])));
    }

    public function isVisibleTo(?User $user): bool
    {
        return (bool) $user?->allowed($this->accessSection().'.view');
    }

    public function accessSection(): string
    {
        return $this->kind === 'team' ? 'teampay' : 'expenses';
    }

    public function getNumberAttribute(): string
    {
        return ($this->kind === 'team' ? 'TEAM-' : 'EXP-').str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    public function getPayableAttribute(): float
    {
        return round((float) $this->amount - (float) $this->deduction, 2);
    }

    public function getBalanceAttribute(): float
    {
        return $this->state === 'confirmed' ? round($this->payable - (float) $this->paid, 2) : 0;
    }

    public function getPayeeAttribute(): ?string
    {
        return $this->user?->name ?? $this->vendor?->name;
    }

    /** @return array{0: string, 1: string} label and badge */
    public function getStatusAttribute(): array
    {
        return match (true) {
            $this->state !== 'confirmed'    => [self::STATES[$this->state], $this->state === 'void' ? 'badge-red' : 'badge-yellow'],
            $this->balance <= 0             => ['Paid', 'badge-ok'],
            (bool) $this->due_date?->lt(today()) => ['Overdue', 'badge-red'],
            (float) $this->paid > 0         => ['Partly paid', 'badge-purple'],
            default                         => ['Unpaid', 'badge-warn'],
        };
    }

    protected function activitySubject(): string
    {
        return $this->kind === 'team' ? 'team payment' : 'expense';
    }

    /** The activity list is seen by more people than the pay itself. */
    protected function activityTitle(): string
    {
        return $this->kind === 'team' ? $this->number : $this->title;
    }

    public function activityUrl(): string
    {
        return route('admin.finance.'.($this->kind === 'team' ? 'team' : 'expenses').'.show', $this->id, false);
    }
}
