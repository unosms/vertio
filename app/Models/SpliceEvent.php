<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SpliceEvent extends Model
{
    protected $fillable = [
        'closure_id',
        'tray_id',
        'fiber_a_id',
        'fiber_b_id',
        'loss_db',
        'splice_type',
        'notes',
        'spliced_at',
    ];

    protected $casts = [
        'spliced_at' => 'datetime',
    ];

    public function closure(): BelongsTo
    {
        return $this->belongsTo(ManholeClosure::class, 'closure_id');
    }

    public function tray(): BelongsTo
    {
        return $this->belongsTo(ClosureTray::class, 'tray_id');
    }

    public function fiberA(): BelongsTo
    {
        return $this->belongsTo(Fiber::class, 'fiber_a_id');
    }

    public function fiberB(): BelongsTo
    {
        return $this->belongsTo(Fiber::class, 'fiber_b_id');
    }
}
