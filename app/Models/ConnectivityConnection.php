<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConnectivityConnection extends Model
{
    protected $table = 'connectivity_connections';

    protected $fillable = [
        'box_id',
        'from_endpoint_type',
        'from_endpoint_id',
        'from_endpoint_ref_type',
        'to_endpoint_type',
        'to_endpoint_id',
        'to_endpoint_ref_type',
        'connection_type',
        'is_directional',
        'needs_review',
        'created_by',
        'notes',
    ];

    protected $casts = [
        'is_directional' => 'boolean',
        'needs_review' => 'boolean',
    ];

    public function box(): BelongsTo
    {
        return $this->belongsTo(Box::class, 'box_id');
    }
}

