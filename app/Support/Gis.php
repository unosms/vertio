<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class Gis
{
    /** @var array<string, bool> */
    private static array $geomColumnCache = [];

    private static function fmt(float $value): string
    {
        $str = rtrim(rtrim(sprintf('%.8F', $value), '0'), '.');
        return str_replace(',', '.', $str);
    }

    public static function pointWkt(float $lng, float $lat): string
    {
        return 'POINT(' . self::fmt($lng) . ' ' . self::fmt($lat) . ')';
    }

    /** @param array<int, array{0: float, 1: float}> $routeLngLat */
    public static function lineStringWkt(array $routeLngLat): string
    {
        $pairs = array_map(function ($p) {
            return self::fmt((float)$p[0]) . ' ' . self::fmt((float)$p[1]);
        }, $routeLngLat);
        return 'LINESTRING(' . implode(',', $pairs) . ')';
    }

    public static function usesGeomColumn(string $table): bool
    {
        if (DB::getDriverName() !== 'pgsql') {
            return false;
        }

        if (array_key_exists($table, self::$geomColumnCache)) {
            return self::$geomColumnCache[$table];
        }

        try {
            self::$geomColumnCache[$table] = Schema::hasColumn($table, 'geom');
        } catch (Throwable) {
            self::$geomColumnCache[$table] = false;
        }

        return self::$geomColumnCache[$table];
    }
}
