<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireRole
{
    public function handle(Request $request, Closure $next, string $role): Response
    {
        // EXAM-7: Check the user's role even when they enter the URL directly.
         abort_unless ( $request->user()?->role === $role, 403)   ;

        return $next($request );
    }
}