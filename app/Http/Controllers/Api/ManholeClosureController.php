<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Connection;
use App\Models\Manhole;
use App\Models\ManholeClosure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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

    public function destroy(ManholeClosure $closure)
    {
        $portIds = DB::table('splitter_ports')
            ->join('splitters', 'splitters.id', '=', 'splitter_ports.splitter_id')
            ->where('splitters.closure_id', $closure->id)
            ->pluck('splitter_ports.id')
            ->all();

        Connection::deleteForTypeIds('SPLITTER_PORT', $portIds);
        $fiberIds = DB::table('closure_fibers')
            ->where('closure_id', $closure->id)
            ->pluck('fiber_id')
            ->all();
        Connection::deleteForTypeIds('FIBER', $fiberIds);
        $closure->delete();

        return response()->json(['ok' => true]);
    }
}
