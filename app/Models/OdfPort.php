<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OdfPort extends Model
{
    protected $fillable = ['tray_id', 'port_no', 'status'];

    public function tray(): BelongsTo
    {
        return $this->belongsTo(OdfTray::class, 'tray_id');
    }
}
