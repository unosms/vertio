<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class BoxPort extends Model
{
    protected $fillable = ['closure_id', 'port_no', 'label', 'status'];

    public function closure(): BelongsTo
    {
        return $this->belongsTo(ManholeClosure::class, 'closure_id');
    }

    public function fiberLink(): HasOne
    {
        return $this->hasOne(BoxPortFiber::class, 'box_port_id');
    }
}
