<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Single place that owns the analytics cache key, so every write that
 * changes bookings or machines can clear the cached report.
 */
class AnalyticsCache
{
    public const KEY = 'laundry_facility_analytics_v1';

    public const TTL_SECONDS = 300;

    public static function forget(): void
    {
        Cache::forget(self::KEY);
    }
}
