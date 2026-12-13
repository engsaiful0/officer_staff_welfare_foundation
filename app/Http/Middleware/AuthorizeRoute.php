<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Requires sign-in and the right permission for every web route.
 * The rules live in config/route_permissions.php.
 */
class AuthorizeRoute
{
    public function handle(Request $request, Closure $next): Response
    {
        [$controller, $method] = $this->action($request);

        if ($this->listed('public', $controller, $method)) {
            return $next($request);
        }

        $user = $request->user();
        if (! $user) {
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => 'Please sign in.'], 401)
                : redirect()->guest(route('login'));
        }

        if ($user->isSuperAdmin() || $this->listed('authenticated', $controller, $method)) {
            return $next($request);
        }

        $rules = config('route_permissions.permissions')[$controller] ?? [];
        foreach ((array) ($rules[$method] ?? $rules['*'] ?? []) as $permission) {
            if ($user->hasPermissionTo($permission)) {
                return $next($request);
            }
        }

        abort(403, 'You do not have permission to do this.');
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function action(Request $request): array
    {
        $parts = explode('@', ltrim($request->route()->getActionName(), '\\'), 2);

        return [$parts[0], $parts[1] ?? '__invoke'];
    }

    private function listed(string $group, string $controller, string $method): bool
    {
        return in_array($method, config("route_permissions.$group")[$controller] ?? [], true);
    }
}
