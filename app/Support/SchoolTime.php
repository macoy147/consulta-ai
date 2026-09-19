<?php

namespace App\Support;

use Carbon\Carbon;
use Carbon\CarbonInterface;

/** Local calendar/clock values are Philippine time; stored instants remain UTC. */
final class SchoolTime
{
    public const ZONE = 'Asia/Manila';
    public const LABEL = 'Philippine time (UTC+8)';

    public static function now(): Carbon { return Carbon::now(self::ZONE); }
    public static function today(): Carbon { return self::now()->startOfDay(); }
    public static function at(string $date, string $time = '00:00:00'): Carbon
    {
        return Carbon::parse($date.' '.$time, self::ZONE);
    }
    public static function local(?CarbonInterface $instant): ?Carbon
    {
        return $instant ? Carbon::instance($instant)->copy()->setTimezone(self::ZONE) : null;
    }
    public static function utc(CarbonInterface $instant): Carbon
    {
        return Carbon::instance($instant)->copy()->utc();
    }
    public static function display(?CarbonInterface $instant, string $format = 'M d, Y g:i A'): string
    {
        return self::local($instant)?->format($format) ?? '—';
    }
}
