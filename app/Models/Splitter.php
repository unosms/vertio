<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Splitter extends Model
{
    protected $fillable = ['closure_id', 'ratio', 'in_port_label'];

    public function closure(): BelongsTo
    {
        return $this->belongsTo(ManholeClosure::class, 'closure_id');
    }

    public function ports(): HasMany
    {
        return $this->hasMany(SplitterPort::class)->orderBy('port_no');
    }

    public function mappings(): HasMany
    {
        return $this->hasMany(SplitterMapping::class, 'splitter_id');
    }
}
