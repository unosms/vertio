<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OdfTray extends Model
{
    protected $fillable = ['odf_id', 'tray_no', 'sort_order'];

    public function odf(): BelongsTo
    {
        return $this->belongsTo(Odf::class);
    }

    public function ports(): HasMany
    {
        return $this->hasMany(OdfPort::class, 'tray_id')->orderBy('port_no');
    }
}
