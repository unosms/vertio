<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Box extends Model
{
    protected $table = 'boxes';

    protected $fillable = [
        'node_id',
        'type',
        'name',
        'legacy_closure_id',
        'metadata',
    ];

    protected $casts = [
        'metadata' => 'array',
    ];

    public function node(): BelongsTo
    {
        return $this->belongsTo(Node::class, 'node_id');
    }

    public function ports(): HasMany
    {
        return $this->hasMany(Port::class, 'box_id')->orderBy('port_index');
    }

    public function connectivityConnections(): HasMany
    {
        return $this->hasMany(ConnectivityConnection::class, 'box_id');
    }
}

