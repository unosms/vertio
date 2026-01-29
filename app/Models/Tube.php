<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tube extends Model
{
    protected $fillable = ['cable_id', 'tube_no', 'color'];

    public function cable(): BelongsTo
    {
        return $this->belongsTo(Cable::class);
    }

    public function fibers(): HasMany
    {
        return $this->hasMany(Fiber::class);
    }
}
