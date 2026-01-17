<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Fiber extends Model
{
    protected $fillable = ['cable_id', 'tube_id', 'fiber_no', 'color', 'status'];
}
