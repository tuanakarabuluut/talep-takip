<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTokenCanWrite
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->attributes->get('api_token')?->can_write, 403, 'Bu anahtar yalnızca okuma yapabilir.');

        return $next($request);
    }
}
