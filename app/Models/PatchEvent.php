<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PatchEvent extends Model
{
    protected $fillable = [
        'from_type',
        'from_id',
        'to_type',
        'to_id',
        'patch_cord_id',
        'length_m',
        'connector_type',
        'notes',
        'patched_at',
    ];

    protected $casts = [
        'patched_at' => 'datetime',
    ];

    public function patchCord(): BelongsTo
    {
        return $this->belongsTo(PatchCord::class, 'patch_cord_id');
    }
}
