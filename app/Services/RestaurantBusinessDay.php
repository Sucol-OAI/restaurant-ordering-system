<?php

namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class RestaurantBusinessDay
{
    public const TIMEZONE = 'Asia/Manila';

    public static function date(?string $date = null): Carbon
    {
        return $date === null ? Carbon::today(self::TIMEZONE) : Carbon::parse($date, self::TIMEZONE);
    }

    public static function local(CarbonInterface $timestamp): CarbonInterface
    {
        return $timestamp->avoidMutation()->timezone(self::TIMEZONE);
    }

    public static function startUtc(Carbon $date): Carbon
    {
        return $date->copy()->startOfDay()->utc();
    }

    public static function nextStartUtc(Carbon $date): Carbon
    {
        return self::startUtc($date->copy()->addDay());
    }

    public static function constrain(Builder $query, string $column, Carbon $firstDate, ?Carbon $lastDate = null): Builder
    {
        return $query->where($column, '>=', self::startUtc($firstDate))
            ->where($column, '<', self::nextStartUtc($lastDate ?? $firstDate));
    }
}
