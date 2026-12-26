<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;

class Document extends Model
{
    use LogsActivity;

    protected $fillable = ['type', 'number', 'title', 'client_id', 'client_name', 'status', 'issue_date', 'due_date', 'currency', 'data'];

    protected $casts = ['data' => 'array', 'issue_date' => 'date', 'due_date' => 'date', 'paid_at' => 'datetime', 'total' => 'decimal:2'];

    protected static function booted(): void
    {
        static::saving(function (Document $doc) {
            $doc->total = static::totals($doc->data ?? [])['total'];
            $doc->paid_at = $doc->type === 'invoice' && $doc->status === 'paid' ? ($doc->paid_at ?? now()) : null;
        });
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

    public function getIsOverdueAttribute(): bool
    {
        return $this->type === 'invoice' && in_array($this->status, ['pending', 'unpaid']) && $this->due_date?->lt(today());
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
