<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LegacyConnectionMap extends Model
{
    protected $table = 'legacy_connection_maps';

    protected $fillable = [
        'source_type',
        'source_id',
        'connectivity_connection_id',
        'needs_review',
        'notes',
    ];

    protected $casts = [
        'needs_review' => 'boolean',
    ];

    public function connectivityConnection(): BelongsTo
    {
        return $this->belongsTo(
            ConnectivityConnection::class,
            'connectivity_connection_id',
        );
    }
}

