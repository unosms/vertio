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
            'name' => ['nullable', 'string', 'max:255'],
            'type' => ['nullable', 'in:FSB,FSSB,FCB,FCSB'],
        ]);

        $type = strtoupper($data['type'] ?? 'FSB');
        $name = ManholeClosure::nextNameForType($type);

        $closure = ManholeClosure::create([
            'manhole_id' => $manhole->id,
            'name' => $name,
            'type' => $type,
        ]);

        return response()->json(['id' => $closure->id], 201);
    }

    public function destroy(ManholeClosure $closure)
    {
        DB::transaction(function () use ($closure) {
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

            $boxPortIds = DB::table('box_ports')
                ->where('closure_id', $closure->id)
                ->pluck('id')
                ->all();
            Connection::deleteForTypeIds('BOX_PORT', $boxPortIds);

            Connection::deleteForTypeIds('CLOSURE', [$closure->id]);
            $closure->delete();
        });

        return response()->json(['ok' => true]);
    }
}
