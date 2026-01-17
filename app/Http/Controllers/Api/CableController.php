<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\CableProvisioner;
use Illuminate\Http\Request;

class CableController extends Controller
{
    public function store(Request $request, CableProvisioner $prov)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'fiber_count' => ['required', 'integer', 'min:1', 'max:1728'],
            'tube_count'  => ['required', 'integer', 'min:1', 'max:144'],

            'a.type' => ['required', 'in:SITE,MANHOLE,BUILDING'],
            'a.id'   => ['required', 'integer', 'min:1'],
            'b.type' => ['required', 'in:SITE,MANHOLE,BUILDING'],
            'b.id'   => ['required', 'integer', 'min:1'],

            'route' => ['required', 'array', 'min:2'],
            'route.*' => ['required', 'array', 'size:2'],
            'route.*.0' => ['required', 'numeric'], // lng
            'route.*.1' => ['required', 'numeric'], // lat
        ], [
            'fiber_count.min' => 'fiber_count must be > 0',
            'tube_count.min' => 'tube_count must be > 0',
        ]);

        $cable = $prov->createCable($data, $data['route']);

        return response()->json(['id' => $cable->id], 201);
    }
}
