<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PatchCord extends Model
{
    protected $fillable = [
        'label',
        'length_m',
        'connector_type',
        'color',
        'notes',
    ];

    public function patches(): HasMany
    {
        return $this->hasMany(PatchEvent::class, 'patch_cord_id');
    }
}
