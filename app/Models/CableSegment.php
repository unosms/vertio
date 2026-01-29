<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CableSegment extends Model
{
    protected $fillable = [
        'cable_id',
        'sequence',
        'from_type',
        'from_id',
        'to_type',
        'to_id',
        'length_m',
        'notes',
    ];

    public function cable(): BelongsTo
    {
        return $this->belongsTo(Cable::class);
    }
}
