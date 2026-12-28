<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** The date range chosen on a finance page. */
class Period
{
    public const OPTIONS = ['today' => 'Today', 'week' => 'This week', 'month' => 'This month', 'last_month' => 'Previous month', 'quarter' => 'This quarter', 'year' => 'This year', 'custom' => 'Custom'];

    public function __construct(public string $key, public Carbon $from, public Carbon $to) {}

    public static function from(Request $request, string $default = 'month'): self
    {
        $data = $request->validate(['period' => 'nullable|in:'.implode(',', array_keys(self::OPTIONS)), 'from' => 'nullable|required_if:period,custom|date', 'to' => 'nullable|required_if:period,custom|date|after_or_equal:from']);
        $key = $data['period'] ?? $default;
        [$from, $to] = match ($key) {
            'today'      => [today(), today()],
            'week'       => [today()->startOfWeek(), today()->endOfWeek()],
            'last_month' => [today()->subMonthNoOverflow()->startOfMonth(), today()->subMonthNoOverflow()->endOfMonth()],
            'quarter'    => [today()->startOfQuarter(), today()->endOfQuarter()],
            'year'       => [today()->startOfYear(), today()->endOfYear()],
            'custom'     => [Carbon::parse($data['from']), Carbon::parse($data['to'])],
            default      => [today()->startOfMonth(), today()->endOfMonth()],
        };

        return new self($key, $from->startOfDay(), $to->startOfDay());
    }

    /** @return array{0: string, 1: string} for whereBetween on a date column */
    public function range(): array
    {
        return [$this->from->toDateString(), $this->to->toDateString().' 23:59:59'];
    }

    public function label(): string
    {
        return $this->from->isSameDay($this->to) ? $this->from->format('j M Y') : $this->from->format('j M Y').' to '.$this->to->format('j M Y');
    }
}
