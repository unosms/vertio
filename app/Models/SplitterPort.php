<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SplitterPort extends Model
{
    protected $fillable = ['splitter_id', 'port_no', 'status'];

    public function splitter(): BelongsTo
    {
        return $this->belongsTo(Splitter::class);
    }
}
