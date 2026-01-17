<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Connection extends Model
{
    protected $fillable = [
        'a_type',
        'a_id',
        'b_type',
        'b_id',
        'note',
    ];
}
