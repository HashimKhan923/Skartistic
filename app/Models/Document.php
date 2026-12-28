<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use App\Models\Concerns\RecordAccess;
use Illuminate\Database\Eloquent\Builder;
use App\Support\Finance;
use App\Support\Ledger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Document extends Model
{
    use LogsActivity, RecordAccess;

    protected $fillable = ['type', 'number', 'title', 'client_id', 'project_id', 'client_name', 'status', 'issue_date', 'due_date', 'currency', 'data'];

    protected $casts = ['data' => 'array', 'issue_date' => 'date', 'due_date' => 'date', 'paid_at' => 'datetime', 'total' => 'decimal:2', 'received' => 'decimal:2', 'adjusted' => 'decimal:2'];

    /** Invoice states in which money is still expected. "Partly paid" and "Paid" come from recorded payments only. */
    public const OPEN = ['pending', 'unpaid', 'partial'];

    /** True while App\Support\Finance writes the payment figures itself. */
    public bool $settling = false;

    protected static function booted(): void
    {
        static::saving(function (Document $doc) {
            $doc->total = static::totals($doc->data ?? [])['total'];
            if ($doc->type !== 'invoice') {
                $doc->paid_at = null;
            } elseif (! $doc->settling) {
                $doc->checkPayments();
            }
        });
        static::saved(fn (Document $doc) => $doc->type === 'invoice' && ! $doc->settling ? Finance::syncInvoice($doc) : null);
        static::deleting(function (Document $doc) {
            if ($doc->type !== 'invoice') {
                return;
            }
            if (PaymentAllocation::where('document_id', $doc->id)->exists() || InvoiceAdjustment::where('document_id', $doc->id)->exists()) {
                throw new \DomainException($doc->number.' has payments or notes in its history, so it cannot be deleted. Use a credit note to cancel it.');
            }
            $doc->status = 'draft';
            Finance::syncInvoice($doc);
            // The daily job must not make a deleted invoice again
            ContractPeriod::where('document_id', $doc->id)->update(['document_id' => null, 'skipped' => 'Invoice '.$doc->number.' was deleted']);
        });
    }

    public function save(array $options = [])
    {
        return DB::transaction(fn () => parent::save($options));
    }

    public function delete()
    {
        return DB::transaction(fn () => parent::delete());
    }

    /** What is allowed on an invoice that already has payments or notes, and the status that follows from them. */
    private function checkPayments(): void
    {
        $touched = $this->exists && ((float) $this->received || (float) $this->adjusted);
        if (! $touched) {
            if (in_array($this->status, ['paid', 'partial'])) {
                throw new \DomainException('Record the payment to mark this invoice as paid.');
            }
            $this->paid_at = null;

            return;
        }
        if ($this->status === 'draft' || $this->isDirty('currency') || ($this->isDirty('client_id') && $this->getOriginal('client_id'))) {
            throw new \DomainException('This invoice has payments or notes, so it cannot go back to draft or change its client or currency.');
        }
        if (Ledger::cents($this->balance) < 0) {
            throw new \DomainException('The new total is lower than what was already received. Refund or move the payment first.');
        }
        if ((float) $this->received || Ledger::cents($this->balance) === 0) {
            $this->status = Ledger::cents($this->balance) === 0 ? 'paid' : 'partial';
        } elseif (in_array($this->status, ['paid', 'partial'])) {
            $this->status = 'pending';
        }
        $this->paid_at = $this->status === 'paid' ? ($this->paid_at ?? now()) : null;
    }

    public function getBalanceAttribute(): float
    {
        return round((float) $this->total + (float) $this->adjusted - (float) $this->received, 2);
    }

    public function allocations()
    {
        return $this->hasMany(PaymentAllocation::class)->latest('id');
    }

    public function adjustments()
    {
        return $this->hasMany(InvoiceAdjustment::class)->latest('id');
    }

    /** Same arithmetic as public/js/documents.js; this one is what gets stored. */
    public static function totals(array $data): array
    {
        $num = fn ($value) => is_numeric($value) ? (float) $value : 0.0;
        $subtotal = 0.0;
        foreach ($data['items'] ?? [] as $item) {
            $subtotal += round($num($item['qty'] ?? 0) * $num($item['price'] ?? 0), 2);
        }
        $discount = $num($data['discount'] ?? 0);
        $discount = ($data['discount_type'] ?? 'percent') === 'percent' ? $subtotal * min(max($discount, 0), 100) / 100 : min(max($discount, 0), $subtotal);
        $discount = round($discount, 2);
        $tax = round(($subtotal - $discount) * max($num($data['tax'] ?? 0), 0) / 100, 2);

        return ['subtotal' => $subtotal, 'discount' => $discount, 'tax' => $tax, 'total' => round($subtotal - $discount + $tax, 2)];
    }

    public static function nextNumber(string $type): string
    {
        $prefix = config("documents.types.$type.prefix").'-';
        $last = static::where('type', $type)->where('number', 'like', $prefix.'%')->pluck('number')
            ->map(fn ($number) => (int) preg_replace('/\D/', '', substr($number, strlen($prefix))))->max() ?? 0;

        return $prefix.str_pad($last + 1, 4, '0', STR_PAD_LEFT);
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function accessSection(): string
    {
        return $this->type;
    }

    protected function assignedTo(Builder $query, User $user): void
    {
        $query->whereIn('client_id', $user->grantedRecords('client'))->orWhereHas('project.members', fn ($q) => $q->whereKey($user->id));
    }

    /** Every document type this person may see, each limited to its own scope. */
    public function scopeVisibleInAnyType(Builder $query, User $user): Builder
    {
        return $query->where(function ($q) use ($user) {
            foreach (array_keys(config('documents.types')) as $type) {
                $q->orWhere(fn ($one) => $one->where('type', $type)->visibleTo($user, $type));
            }
        });
    }

    public function getIsOverdueAttribute(): bool
    {
        return $this->type === 'invoice' && in_array($this->status, self::OPEN) && $this->due_date?->lt(today());
    }

    protected function activitySubject(): string
    {
        return $this->type;
    }

    protected function activityTitle(): string
    {
        return trim($this->number.' '.($this->client_name ?: $this->title));
    }

    public function activityUrl(): string
    {
        return route('admin.documents.edit', [$this->type, $this->id], false);
    }
}
