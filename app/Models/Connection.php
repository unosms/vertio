<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Connection extends Model
{
    protected $fillable = [
        'a_type',
        'a_id',
        'b_type',
        'b_id',
        'note',
        'color',
    ];

    public static function deleteForTypeIds(string $type, array $ids): void
    {
        if (!$ids) {
            return;
        }

        static::query()
            ->where(function ($query) use ($type, $ids) {
                $query->where('a_type', $type)->whereIn('a_id', $ids);
            })
            ->orWhere(function ($query) use ($type, $ids) {
                $query->where('b_type', $type)->whereIn('b_id', $ids);
            })
            ->delete();
    }
}
