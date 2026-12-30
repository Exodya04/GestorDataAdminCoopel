<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * El panel enseña los escaneos de todos. A quien solo tiene cuenta para escanear se le manda al escáner,
 * que además es a donde debe llegar al iniciar sesión.
 */
class EnsureUserIsAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        return $request->user()->is_admin ? $next($request) : redirect()->route('escaner');
    }
}
