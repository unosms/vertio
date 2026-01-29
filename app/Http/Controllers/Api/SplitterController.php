<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Connection;
use App\Models\ManholeClosure;
use App\Models\Splitter;
use App\Models\SplitterPort;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SplitterController extends Controller
{
    public function store(Request $request, ManholeClosure $closure)
    {
        $data = $request->validate([
            'ratio' => ['required', 'in:1:2,1:3,1:4,1:6,1:8,1:16,1:32'],
            'in_port_label' => ['nullable', 'string', 'max:50'],
        ]);

        $ratioPorts = [
            '1:2' => 2,
            '1:3' => 3,
            '1:4' => 4,
            '1:6' => 6,
            '1:8' => 8,
            '1:16' => 16,
            '1:32' => 32,
        ];
        $portCount = $ratioPorts[$data['ratio']];
        $inPortLabel = $data['in_port_label'] ?? 'IN';

        $splitter = DB::transaction(function () use ($closure, $data, $portCount, $inPortLabel) {
            $splitter = Splitter::create([
                'closure_id' => $closure->id,
                'ratio' => $data['ratio'],
                'in_port_label' => $inPortLabel,
            ]);

            SplitterPort::create([
                'splitter_id' => $splitter->id,
                'port_no' => 0,
                'status' => 'input',
            ]);

            for ($portNo = 1; $portNo <= $portCount; $portNo++) {
                SplitterPort::create([
                    'splitter_id' => $splitter->id,
                    'port_no' => $portNo,
                    'status' => 'free',
                ]);
            }

            return $splitter;
        });

        return response()->json(['id' => $splitter->id], 201);
    }

    public function destroy(Splitter $splitter)
    {
        $portIds = SplitterPort::where('splitter_id', $splitter->id)
            ->pluck('id')
            ->all();

        Connection::deleteForTypeIds('SPLITTER_PORT', $portIds);
        $splitter->delete();

        return response()->json(['ok' => true]);
    }
}
