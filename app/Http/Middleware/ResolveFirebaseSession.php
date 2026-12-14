<?php

namespace App\Http\Middleware;

use App\Services\FirebaseSession;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs on every web request: checks the login cookie and brings the session's
 * auth_uid / auth_role in line with it, so pages, check() and current_user()
 * all agree on who is logged in.
 */
class ResolveFirebaseSession
{
    public function handle(Request $request, Closure $next): Response
    {
        app(FirebaseSession::class)->resolve($request);

        return $next($request);
    }
}
