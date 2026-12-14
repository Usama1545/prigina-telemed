<?php

namespace App\Http\Middleware;

use App\Services\FirebaseSession;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Patient and doctor routes: needs a valid, unrevoked login cookie.
 */
class FirebaseAuthMiddleware
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $session = app(FirebaseSession::class);
        $state = $session->resolve($request);

        if (! $state || ! in_array($state['role'], ['patient', 'doctor'], true)) {
            return $this->deny($request);
        }

        if (! $session->stillValid($request)) {
            $session->signOut($request);

            return $this->deny($request);
        }

        $request->merge([
            'auth_uid' => $state['uid'],
            'auth_role' => $state['role'],
        ]);

        return $next($request);
    }

    private function deny(Request $request): Response
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        return redirect('/login');
    }
}
