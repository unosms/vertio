<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ActivityLog extends Model
{
    protected $fillable = [
        'event_type',
        'action',
        'entity_type',
        'entity_id',
        'user_id',
        'session_id',
        'ip_address',
        'user_agent',
        'method',
        'path',
        'route',
        'status_code',
        'request_id',
        'duration_ms',
        'payload',
        'meta',
    ];

    protected $casts = [
        'payload' => 'array',
        'meta' => 'array',
    ];
}
