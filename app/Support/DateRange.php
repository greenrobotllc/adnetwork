<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * Validated report date range taken from ?start=YYYY-MM-DD&end=YYYY-MM-DD.
 * Invalid input silently falls back to the default range.
 */
final readonly class DateRange
{
    public function __construct(
        public CarbonImmutable $start,
        public CarbonImmutable $end,
    ) {}

    /**
     * @param  'today'|'month'  $default
     */
    public static function fromRequest(Request $request, string $default = 'today'): self
    {
        $today = CarbonImmutable::today();
        [$defaultStart, $defaultEnd] = $default === 'month'
            ? [$today->startOfMonth(), $today->endOfMonth()->startOfDay()]
            : [$today, $today];

        $start = self::parse($request->query('start')) ?? $defaultStart;
        $end = self::parse($request->query('end')) ?? $defaultEnd;

        if ($end->lessThan($start)) {
            [$start, $end] = [$end, $start];
        }

        return new self($start, $end);
    }

    public function startString(): string
    {
        return $this->start->toDateString();
    }

    public function endString(): string
    {
        return $this->end->toDateString();
    }

    /**
     * @return array{0: string, 1: string}
     */
    public function toArray(): array
    {
        return [$this->startString(), $this->endString()];
    }

    private static function parse(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);
        } catch (\Throwable) {
            return null;
        }

        return $date && $date->format('Y-m-d') === $value ? $date : null;
    }
}
