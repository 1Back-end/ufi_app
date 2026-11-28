<?php

namespace App\Http\Middleware;

use App\Models\ActivityLogSystem;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class LogSystemActivity
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (
            in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)
            && $response->getStatusCode() < 400
            && !$request->is('api/activity-logs*')
        ) {
            ActivityLogSystem::create([
                'centre_id' => $request->header('centre') ?? auth()->user()?->centre_id,
                'user_id' => auth()->id(),
                'category' => 'action',
                'module' => class_basename($request->route()?->getController() ?? 'System'),
                'event' => strtolower($request->method()),
                'route_or_action' => $request->route()?->getName() ?? $request->path(),
                'meta' => [
                    'method' => $request->method(),
                    'path' => $request->path(),
                    'status' => $response->getStatusCode(),
                ],
            ]);
        }

        return $response;
    }
}
