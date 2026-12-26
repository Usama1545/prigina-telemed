<?php

namespace App\Http\Middleware;

use App\Services\AdminFirebaseSession;
use App\Services\FirestoreService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin routes: needs a valid, unrevoked admin login cookie (its own, apart
 * from the site's) whose user is an active admin.
 */
class AdminAuthMiddleware
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $session = app(AdminFirebaseSession::class);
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

            if (session('admin_uid') === $uid) {
                $request->attributes->set('admin_uid', $uid);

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
            'admin_uid' => $uid,
            'admin_email' => $state['email'] ?? session('admin_email'),
            'admin_name' => $admin['name'] ?? session('admin_name', 'Admin'),
            'is_super_admin' => $admin['isSuperAdmin'] ?? false,
        ]);

        // Tells the models (BaseModel::authorize) this request acts as the
        // admin, not as whoever is logged in to the site in this browser.
        $request->attributes->set('admin_uid', $uid);

        return $next($request);
    }
}
