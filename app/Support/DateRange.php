<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Http\Request;

class DateRange
{
    public const PRESETS = [
        'today' => 'Today',
        'week' => 'This week',
        'month' => 'This month',
        'last30' => 'Last 30 days',
        'custom' => 'Custom range',
    ];

    public Carbon $from;
    public Carbon $to;
    public string $preset;

    public function __construct(Carbon $from, Carbon $to, string $preset)
    {
        $this->from = $from->copy()->startOfDay();
        $this->to = $to->copy()->endOfDay();
        $this->preset = $preset;
    }

    public static function fromRequest(Request $request, string $default = 'month'): self
    {
        $preset = (string) $request->input('range', $default);
        if (! array_key_exists($preset, self::PRESETS)) {
            $preset = $default;
        }

        if ($preset === 'custom') {
            $from = self::parse($request->input('from')) ?? now()->startOfMonth();
            $to = self::parse($request->input('to')) ?? now();
            if ($to->lt($from)) {
                [$from, $to] = [$to, $from];
            }
            if ($from->diffInDays($to) > 731) {
                $from = $to->copy()->subDays(731);
            }

            return new self($from, $to, $preset);
        }

        return self::preset($preset);
    }

    public static function preset(string $preset): self
    {
        $now = now();

        return match ($preset) {
            'today' => new self($now, $now, 'today'),
            'week' => new self($now->copy()->startOfWeek(), $now, 'week'),
            'last30' => new self($now->copy()->subDays(29), $now, 'last30'),
            default => new self($now->copy()->startOfMonth(), $now, 'month'),
        };
    }

    public function days(): int
    {
        return (int) $this->from->copy()->startOfDay()->diffInDays($this->to->copy()->startOfDay()) + 1;
    }

    public function fromDate(): string
    {
        return $this->from->toDateString();
    }

    public function toDate(): string
    {
        return $this->to->toDateString();
    }

    public function label(): string
    {
        return $this->from->format('j M Y') . ' to ' . $this->to->format('j M Y');
    }

    public function query(array $extra = []): array
    {
        return array_merge(['range' => $this->preset, 'from' => $this->fromDate(), 'to' => $this->toDate()], $extra);
    }

    private static function parse($value): ?Carbon
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $value);
        } catch (\Throwable $e) {
            return null;
        }
    }
}
