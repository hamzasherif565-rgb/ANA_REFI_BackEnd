<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    public function handle(Request $request, Closure $next, string $role): Response
    {
        $user = $request->user();
        $allowed = $user && ($user->hasRole($role) || ($role !== 'admin' && $user->hasRole('admin')));

        abort_unless($allowed, 403, 'You are not authorized to perform this action.');

        return $next($request);
    }
}
