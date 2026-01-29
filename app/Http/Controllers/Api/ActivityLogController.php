<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use Illuminate\Http\Request;

class ActivityLogController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'event_type' => 'nullable|string|max:50',
            'action' => 'nullable|string|max:80',
            'entity_type' => 'nullable|string|max:80',
            'entity_id' => 'nullable|integer',
            'payload' => 'nullable|array',
            'meta' => 'nullable|array',
        ]);

        $userId = $request->user()?->id;
        $sessionId = $request->hasSession() ? $request->session()->getId() : null;

        $log = ActivityLog::create([
            'event_type' => $data['event_type'] ?? 'ui.event',
            'action' => $data['action'] ?? null,
            'entity_type' => $data['entity_type'] ?? null,
            'entity_id' => $data['entity_id'] ?? null,
            'user_id' => $userId,
            'session_id' => $sessionId,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'method' => $request->method(),
            'path' => $request->path(),
            'route' => $request->route()?->getName(),
            'status_code' => 200,
            'payload' => $data['payload'] ?? null,
            'meta' => $data['meta'] ?? null,
        ]);

        return response()->json([
            'ok' => true,
            'id' => $log->id,
        ]);
    }
}
