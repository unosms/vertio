<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Manhole;
use App\Models\ManholeClosure;
use Illuminate\Http\Request;

class ManholeClosureController extends Controller
{
    public function store(Request $request, Manhole $manhole)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $closure = ManholeClosure::create([
            'manhole_id' => $manhole->id,
            'name' => $data['name'],
        ]);

        return response()->json(['id' => $closure->id], 201);
    }
}
