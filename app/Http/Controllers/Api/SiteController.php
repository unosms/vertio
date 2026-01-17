<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Site;
use Illuminate\Support\Facades\DB;

class SiteController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'string', 'max:50'],
            'lng'  => ['required', 'numeric'],
            'lat'  => ['required', 'numeric'],
        ]);

        $site = new Site();
        $site->name = $data['name'];
        $site->type = $data['type'];

        // SRID 4326 (WGS84), store as PostGIS geometry(Point,4326)
        $site->geom = DB::raw("ST_SetSRID(ST_MakePoint({$data['lng']}, {$data['lat']}), 4326)");

        $site->save();

        return response()->json([
            'id' => $site->id,
            'ok' => true,
        ]);
    }
}
