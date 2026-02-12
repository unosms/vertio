<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Building extends Model
{
    protected $fillable = ['name', 'customers_count', 'description', 'lng', 'lat'];

    public function closures(): HasMany
    {
        return $this->hasMany(ManholeClosure::class, 'building_id');
    }

    public function terminalPorts(): HasMany
    {
        return $this->hasMany(TerminalPort::class, 'building_id');
    }
}
