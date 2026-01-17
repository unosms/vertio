<?php

namespace App\Support;

class Gis
{
    public static function pointWkt(float $lng, float $lat): string
    {
        return "POINT($lng $lat)";
    }

    /** @param array<int, array{0: float, 1: float}> $routeLngLat */
    public static function lineStringWkt(array $routeLngLat): string
    {
        $pairs = array_map(fn($p) => $p[0] . ' ' . $p[1], $routeLngLat);
        return 'LINESTRING(' . implode(',', $pairs) . ')';
    }
}
