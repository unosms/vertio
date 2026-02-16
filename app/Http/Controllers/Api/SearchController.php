<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SearchController extends Controller
{
    public function customerUsernames(Request $request)
    {
        $data = $request->validate([
            'query' => ['required', 'string', 'max:120'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $query = trim((string) ($data['query'] ?? ''));
        if ($query === '') {
            return response()->json(['results' => []]);
        }

        $limit = (int) ($data['limit'] ?? 10);
        $needle = mb_strtolower($query);
        $like = '%' . $needle . '%';
        $prefix = $needle . '%';

        $rows = DB::table('splitter_ports as sp')
            ->join('splitters as s', 's.id', '=', 'sp.splitter_id')
            ->join('closures as c', 'c.id', '=', 's.closure_id')
            ->join('buildings as b', 'b.id', '=', 'c.building_id')
            ->whereNotNull('sp.customer_username')
            ->whereRaw("TRIM(sp.customer_username) <> ''")
            ->whereRaw('LOWER(sp.customer_username) LIKE ?', [$like])
            ->orderByRaw(
                'CASE
                    WHEN LOWER(sp.customer_username) = ? THEN 0
                    WHEN LOWER(sp.customer_username) LIKE ? THEN 1
                    ELSE 2
                 END',
                [$needle, $prefix],
            )
            ->orderBy('sp.customer_username')
            ->orderBy('b.name')
            ->orderBy('c.name')
            ->orderBy('sp.port_no')
            ->limit($limit * 5)
            ->get([
                'sp.id as splitter_port_id',
                'sp.port_no as splitter_port_no',
                'sp.customer_username',
                'sp.customer_name',
                'sp.customer_external_id',
                's.id as splitter_id',
                'c.id as closure_id',
                'c.name as closure_name',
                'b.id as building_id',
                'b.name as building_name',
            ]);

        $results = [];
        $seen = [];
        foreach ($rows as $row) {
            $username = trim((string) ($row->customer_username ?? ''));
            $buildingId = (int) ($row->building_id ?? 0);
            if ($username === '' || $buildingId <= 0) {
                continue;
            }

            $dedupeKey = mb_strtolower($username) . '|' . $buildingId;
            if (isset($seen[$dedupeKey])) {
                continue;
            }
            $seen[$dedupeKey] = true;

            $results[] = [
                'customer_username' => $username,
                'customer_name' => $row->customer_name,
                'customer_external_id' => $row->customer_external_id,
                'splitter_port_id' => (int) $row->splitter_port_id,
                'splitter_port_no' => (int) $row->splitter_port_no,
                'splitter_id' => (int) $row->splitter_id,
                'closure_id' => (int) $row->closure_id,
                'closure_name' => $row->closure_name,
                'building_id' => $buildingId,
                'building_name' => $row->building_name,
            ];

            if (count($results) >= $limit) {
                break;
            }
        }

        return response()->json([
            'results' => $results,
        ]);
    }
}

