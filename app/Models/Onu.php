<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Onu extends Model
{
    protected $fillable = [
        'site_id',
        'name',
        'vendor',
        'model',
        'serial_number',
        'mgmt_ip',
        'rack',
        'u_position',
        'status',
        'notes',
    ];

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function ports(): HasMany
    {
        return $this->hasMany(OnuPort::class)
            ->orderBy('port_number');
    }
}
