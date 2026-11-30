<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class OperationalReportPeriod
{
    public const MAX_DAYS = 366;

    public const PRESETS = [
        'today' => 'Today', 'week' => 'This week to date', 'month' => 'This month to date',
        'rolling' => 'Last 7 days', 'custom' => 'Custom range',
    ];

    public const GROUPS = ['day' => 'Daily', 'week' => 'Weekly', 'month' => 'Monthly'];

    public function __construct(
        public readonly Carbon $from,
        public readonly Carbon $to,
        public readonly string $preset = 'custom',
        public readonly string $group = 'day',
    ) {}

    public static function rules(): array
    {
        return [
            'preset' => ['nullable', Rule::in(array_keys(self::PRESETS))],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'group' => ['nullable', Rule::in(array_keys(self::GROUPS))],
        ];
    }

    public static function fromFilters(array $filters): self
    {
        $today = RestaurantBusinessDay::date();
        $preset = $filters['preset'] ?? (isset($filters['from']) || isset($filters['to']) ? 'custom' : 'today');
        $from = match ($preset) {
            'custom' => RestaurantBusinessDay::date($filters['from'] ?? $filters['to'] ?? null),
            'week' => $today->copy()->startOfWeek(Carbon::MONDAY),
            'month' => $today->copy()->startOfMonth(),
            'rolling' => $today->copy()->subDays(6),
            default => $today,
        };
        $to = $preset === 'custom' ? RestaurantBusinessDay::date($filters['to'] ?? $from->toDateString()) : $today;

        return new self($from, $to, $preset, $filters['group'] ?? 'day');
    }

    public function days(): int
    {
        return (int) $this->from->diffInDays($this->to) + 1;
    }

    public function preceding(): self
    {
        return new self($this->from->copy()->subDays($this->days()), $this->from->copy()->subDay());
    }

    public function constrain(Builder $query, string $column): Builder
    {
        return $query->where($column, '>=', RestaurantBusinessDay::startUtc($this->from))
            ->where($column, '<', RestaurantBusinessDay::nextStartUtc($this->to));
    }

    public function parameters(bool $freezeDates = false): array
    {
        $preset = $freezeDates ? 'custom' : $this->preset;

        return ['preset' => $preset, 'group' => $this->group] + ($preset === 'custom'
            ? ['from' => $this->from->toDateString(), 'to' => $this->to->toDateString()]
            : []);
    }

    public static function localDate(string $column): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? "DATE({$column}, '+8 hours')"
            : "DATE(DATE_ADD({$column}, INTERVAL 8 HOUR))";
    }

    public static function localHour(string $column): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? "CAST(STRFTIME('%H', {$column}, '+8 hours') AS INTEGER)"
            : "HOUR(DATE_ADD({$column}, INTERVAL 8 HOUR))";
    }

    /** @param Collection<int, object> $daily Rows with a local day and the requested numeric columns. */
    public function trend(Collection $daily, array $columns): array
    {
        $buckets = [];
        for ($day = $this->from->copy(); $day->lte($this->to); $day->addDay()) {
            $start = match ($this->group) {
                'week' => $day->copy()->startOfWeek(Carbon::MONDAY),
                'month' => $day->copy()->startOfMonth(),
                default => $day->copy(),
            };
            $end = match ($this->group) {
                'week' => $start->copy()->addDays(6),
                'month' => $start->copy()->endOfMonth()->startOfDay(),
                default => $start->copy(),
            };
            $first = $start->lt($this->from) ? $this->from : $start;
            $last = $end->gt($this->to) ? $this->to : $end;
            $key = $start->toDateString();
            $buckets[$key] ??= [
                'label' => $first->format('j M Y').($first->isSameDay($last) ? '' : ' – '.$last->format('j M Y')),
                'partial' => $first->gt($start) || $last->lt($end),
            ] + array_fill_keys($columns, 0);
            foreach ($daily->get($day->toDateString(), []) as $row) {
                foreach ($columns as $column) {
                    $buckets[$key][$column] += (int) ($row->{$column} ?? 0);
                }
            }
        }

        return array_values($buckets);
    }
}
