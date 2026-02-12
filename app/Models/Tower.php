<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tower extends Model
{
    protected $fillable = ['name', 'description', 'lng', 'lat'];

    public function closures(): HasMany
    {
        return $this->hasMany(ManholeClosure::class, 'tower_id');
    }
}
