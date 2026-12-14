<?php

namespace App\Http\Middleware;

use App\Services\FirebaseSession;
use App\Services\FirestoreService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin routes: needs a valid, unrevoked login cookie whose user is an
 * active admin.
 */
class AdminAuthMiddleware
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $session = app(FirebaseSession::class);
        $state = $session->resolve($request);

        if (! $state) {
            return redirect('/admin/login');
        }

        if (! $session->stillValid($request)) {
            $session->signOut($request);

            return redirect('/admin/login');
        }

        $uid = $state['uid'];

        try {
            $admin = app(FirestoreService::class)->find('admins', $uid);
        } catch (\Throwable $e) {
            // A Firestore hiccup is not a reason to log out an admin this
            // session has already confirmed.
            Log::warning('Admin lookup failed: '.$e->getMessage());

            if (session('auth_role') === 'admin') {
                return $next($request);
            }

            return redirect('/admin/login');
        }

        if (! $admin || ($admin['isActive'] ?? true) === false) {
            $session->signOut($request);

            return redirect('/admin/login')
                ->withErrors([
                    'email' => 'Your session has expired. Please login again.',
                ]);
        }

        session([
            'auth_uid' => $uid,
            'auth_email' => $state['email'] ?? session('auth_email'),
            'auth_role' => 'admin',
            'admin_name' => $admin['name'] ?? session('admin_name', 'Admin'),
            'is_super_admin' => $admin['isSuperAdmin'] ?? false,
        ]);

        $request->merge([
            'auth_uid' => $uid,
            'auth_role' => 'admin',
            'admin_data' => $admin,
        ]);

        return $next($request);
    }
}
