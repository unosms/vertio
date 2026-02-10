<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Olt extends Model
{
    protected $fillable = [
        'site_id',
        'name',
        'ip',
        'vendor',
        'model',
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

    public function boards(): HasMany
    {
        return $this->hasMany(OltBoard::class)
            ->orderBy('sort_order')
            ->orderBy('slot_number');
    }
}
