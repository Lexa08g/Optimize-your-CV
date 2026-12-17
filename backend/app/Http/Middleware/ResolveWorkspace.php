<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves an anonymous browser-local workspace ID from the X-Workspace-Id header
 * so anyone can use the open-source app immediately without registration or login,
 * while keeping data separated per browser workspace.
 */
class ResolveWorkspace
{
    public function handle(Request $request, Closure $next): Response
    {
        $raw = trim((string) $request->header('X-Workspace-Id', 'default'));

        if ($raw === '' || ! preg_match('/^[A-Za-z0-9_\-]{4,64}$/', $raw)) {
            $raw = 'default';
        }

        $request->attributes->set('workspace_id', $raw);

        return $next($request);
    }
}
