<?php

namespace App\Http\Middleware;

use App\Models\ActivityLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class LogApiActivity
{
    protected array $sensitiveKeys = [
        'password',
        'password_confirmation',
        'token',
        'secret',
        'authorization',
        'api_key',
    ];

    public function handle(Request $request, Closure $next)
    {
        $request->attributes->set('activity_request_id', (string) Str::uuid());
        $request->attributes->set('activity_start', microtime(true));
        return $next($request);
    }

    public function terminate(Request $request, $response): void
    {
        if ($request->is('api/logs')) {
            return;
        }

        $start = $request->attributes->get('activity_start');
        $duration = null;
        if ($start) {
            $duration = (int) round((microtime(true) - $start) * 1000);
        }

        $method = strtoupper($request->getMethod());
        $payload = null;
        if (!in_array($method, ['GET', 'HEAD'], true)) {
            $payload = $this->sanitizePayload($request->all());
        }

        $route = $request->route();
        $routeName = $route?->getName();
        $routeParams = $route?->parameters() ?? [];
        $query = $request->query();

        ActivityLog::create([
            'event_type' => 'api.request',
            'action' => $method,
            'user_id' => $request->user()?->id,
            'session_id' => $request->hasSession() ? $request->session()->getId() : null,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'method' => $method,
            'path' => $request->path(),
            'route' => $routeName,
            'status_code' => method_exists($response, 'getStatusCode')
                ? $response->getStatusCode()
                : null,
            'request_id' => $request->attributes->get('activity_request_id'),
            'duration_ms' => $duration,
            'payload' => $payload,
            'meta' => [
                'route_params' => $routeParams,
                'query' => $query,
            ],
        ]);
    }

    protected function sanitizePayload(array $payload): array
    {
        $clean = [];
        foreach ($payload as $key => $value) {
            if (in_array($key, $this->sensitiveKeys, true)) {
                $clean[$key] = '[REDACTED]';
                continue;
            }
            if (is_array($value)) {
                $clean[$key] = $this->sanitizePayload($value);
                continue;
            }
            $clean[$key] = $value;
        }
        return $clean;
    }
}
