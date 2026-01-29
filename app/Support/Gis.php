<?php

namespace App\Support;

class Gis
{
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
}
