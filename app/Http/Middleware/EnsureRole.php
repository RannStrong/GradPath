<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    /**
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(401, 'Unauthenticated.');
        }

        $userRole = $user->role?->value;

        if (! is_string($userRole) || ! in_array($userRole, $roles, true)) {
            abort(403, 'Anda tidak berwenang mengakses resource ini.');
        }

        return $next($request);
    }
}
