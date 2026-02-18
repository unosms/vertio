<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class AssetName
{
    private const MIN_DIGITS = 3;
    private const MAX_DIGITS = 5;

    public static function nextUniqueForTable(string $table, string $prefix): string
    {
        $base = strtoupper(trim($prefix));
        if ($base === '') {
            $base = 'ASSET';
        }

        $existing = DB::table($table)
            ->whereNotNull('name')
            ->pluck('name')
            ->map(fn($value) => strtoupper(trim((string) $value)))
            ->filter(fn($value) => $value !== '')
            ->values()
            ->all();

        $existingSet = [];
        $max = 0;
        $pattern = '/^' . preg_quote($base, '/') . '\-(\d+)$/i';
        foreach ($existing as $name) {
            $existingSet[$name] = true;
            if (!preg_match($pattern, $name, $match)) {
                continue;
            }
            if (strlen($match[1]) > self::MAX_DIGITS) {
                continue;
            }
            $number = (int) $match[1];
            if ($number > $max) {
                $max = $number;
            }
        }

        $next = $max > 0 ? $max + 1 : 1;
        do {
            $candidate = $base . '-' . self::formatNumber($next);
            $next++;
        } while (isset($existingSet[strtoupper($candidate)]));

        return $candidate;
    }

    private static function formatNumber(int $number): string
    {
        $safe = max(1, $number);
        $digits = (string) $safe;
        $width = max(self::MIN_DIGITS, strlen($digits));
        return str_pad($digits, $width, '0', STR_PAD_LEFT);
    }
}
