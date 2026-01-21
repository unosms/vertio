<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Connection;
use App\Models\ManholeClosure;
use App\Models\Tower;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TowerClosureController extends Controller
{
    public function store(Request $request, Tower $tower)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $closure = ManholeClosure::create([
            'tower_id' => $tower->id,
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
