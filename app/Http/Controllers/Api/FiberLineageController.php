<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Fiber;
use App\Services\FiberLineageService;
use Illuminate\Http\Request;

class FiberLineageController extends Controller
{
    public function show(Request $request, Fiber $fiber, FiberLineageService $service)
    {
        $data = $request->validate([
            'depth' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $depth = (int) ($data['depth'] ?? 20);

        return response()->json(
            $service->describe((int) $fiber->id, $depth),
        );
    }
}
