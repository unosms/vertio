<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Odf extends Model
{
    protected $fillable = [
        'site_id',
        'name',
        'location_note',
        'rack',
        'u_position',
        'capacity_ports',
        'notes',
    ];

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function trays(): HasMany
    {
        return $this->hasMany(OdfTray::class)
            ->orderBy('sort_order')
            ->orderBy('tray_no');
    }
}
