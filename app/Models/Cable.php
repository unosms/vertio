<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Cable extends Model
{
    protected $fillable = [
        'name',
        'fiber_count',
        'tube_count',
        'a_type',
        'a_id',
        'b_type',
        'b_id'
    ];

    public function tubes(): HasMany
    {
        return $this->hasMany(Tube::class);
    }
    public function fibers(): HasMany
    {
        return $this->hasMany(Fiber::class);
    }
}
