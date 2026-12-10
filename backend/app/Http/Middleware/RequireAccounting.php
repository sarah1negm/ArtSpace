<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Server-side role check: only accountants and admins may use the accounting API. */
class RequireAccounting
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(in_array($request->user()?->role, ['accountant', 'admin'], true), 403);

        return $next($request);
    }
}
