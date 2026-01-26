<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Site extends Model
{
    protected $fillable = ['name', 'type', 'description'];

    public function odfs(): HasMany
    {
        return $this->hasMany(Odf::class);
    }

    public function olts(): HasMany
    {
        return $this->hasMany(Olt::class);
    }
}
