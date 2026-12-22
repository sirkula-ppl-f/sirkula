<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasRole
{
    /**
     * Tolak (403) user yang role-nya tidak termasuk daftar, contoh: role:ADMIN.
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        abort_unless($user !== null && collect($roles)->contains(fn (string $role) => $user->hasRole($role)), 403);

        return $next($request);
    }
}
