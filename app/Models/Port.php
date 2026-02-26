<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Port extends Model
{
    protected $table = 'ports';

    protected $fillable = [
        'box_id',
        'device_type',
        'role',
        'port_index',
        'legacy_type',
        'legacy_id',
        'status',
        'metadata',
    ];

    protected $casts = [
        'metadata' => 'array',
    ];

    public function box(): BelongsTo
    {
        return $this->belongsTo(Box::class, 'box_id');
    }
}

