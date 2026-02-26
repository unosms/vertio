<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Node;
use App\Services\ConnectivityService;
use Illuminate\Http\Request;

class NodeConnectivityController extends Controller
{
    public function lookup(string $type, int $legacyId, ConnectivityService $service)
    {
        $node = $service->lookupLegacyNode($type, $legacyId);
        if (!$node) {
            return response()->json([
                'message' => 'Node was not found.',
            ], 404);
        }

        return response()->json([
            'id' => (int) $node->id,
            'type' => (string) $node->type,
            'name' => (string) $node->name,
            'legacy_type' => (string) $node->legacy_type,
            'legacy_id' => (int) $node->legacy_id,
            'geometry' => $node->geometry,
            'metadata' => $node->metadata,
        ]);
    }

    public function fibers(Node $node, ConnectivityService $service)
    {
        return response()->json($service->nodeFibers($node));
    }

    public function boxes(Node $node, ConnectivityService $service)
    {
        return response()->json($service->nodeBoxes($node));
    }

    public function connectivity(Node $node, ConnectivityService $service)
    {
        return response()->json($service->nodeConnectivity($node));
    }

    public function connect(Request $request, ConnectivityService $service)
    {
        $data = $request->validate([
            'box_id' => ['required', 'integer', 'min:1'],
            'from_endpoint_type' => ['required', 'string', 'in:FIBER,PORT,fiber,port'],
            'from_endpoint_id' => ['required', 'integer', 'min:1'],
            'from_endpoint_ref_type' => ['nullable', 'string', 'max:40'],
            'to_endpoint_type' => ['required', 'string', 'in:FIBER,PORT,fiber,port'],
            'to_endpoint_id' => ['required', 'integer', 'min:1'],
            'to_endpoint_ref_type' => ['nullable', 'string', 'max:40'],
            'connection_type' => ['required', 'string', 'in:SPLICE,PATCH,SPLIT,splice,patch,split'],
            'multicast' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $connection = $service->connect($data, $request->user()?->id);

        return response()->json([
            'ok' => true,
            'connection_id' => (int) $connection->id,
        ], 201);
    }

    public function createSplitter(Request $request, ConnectivityService $service)
    {
        $data = $request->validate([
            'box_id' => ['required', 'integer', 'min:1'],
            'ratio' => ['required', 'string', 'max:20'],
            'in_port_label' => ['nullable', 'string', 'max:100'],
        ]);

        $result = $service->createSplitter($data);

        return response()->json([
            'ok' => true,
            'result' => $result,
        ], 201);
    }

    public function trace(Request $request, ConnectivityService $service)
    {
        $data = $request->validate([
            'endpoint_type' => ['required', 'string', 'in:FIBER,PORT,fiber,port'],
            'endpoint_id' => ['required', 'integer', 'min:1'],
            'endpoint_ref_type' => ['nullable', 'string', 'max:40'],
            'direction' => ['nullable', 'string', 'in:DOWNSTREAM,UPSTREAM,BOTH,downstream,upstream,both'],
        ]);

        return response()->json($service->trace($data));
    }
}

