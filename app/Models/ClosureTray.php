<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ClosureTray extends Model
{
    protected $fillable = ['closure_id', 'tray_no', 'label'];

    public function closure(): BelongsTo
    {
        return $this->belongsTo(ManholeClosure::class, 'closure_id');
    }

    public function splices(): HasMany
    {
        return $this->hasMany(SpliceEvent::class, 'tray_id');
    }
}
