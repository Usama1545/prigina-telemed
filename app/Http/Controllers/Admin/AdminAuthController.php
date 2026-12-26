<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\FirebaseAuthService;
use App\Services\AdminFirebaseSession;
use App\Services\FirestoreService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class AdminAuthController extends Controller
{
    protected $firebaseAuth;

    protected $firestore;

    public function __construct()
    {
        $this->firebaseAuth = app(FirebaseAuthService::class);
        $this->firestore = app(FirestoreService::class);
    }

    /**
     * Show admin login form
     */
    public function showLogin(Request $request)
    {
        // Redirect to dashboard if already logged in to the admin panel
        if (app(AdminFirebaseSession::class)->resolve($request) && session('admin_uid')) {
            return redirect('/admin/index');
        }

        return view('admin.login');
    }

    /**
     * Authenticate admin with Firebase
     */
    public function authenticate(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|email',
            'password' => 'required|min:6',
        ]);

        try {
            // Get Firebase token from frontend (you'll need to integrate Firebase JS SDK)
            $token = $request->input('firebase_token');

            if (! $token) {
                return back()
                    ->withErrors(['email' => 'Invalid credentials. Please try again.'])
                    ->withInput($request->except('password'));
            }

            // Verify token with Firebase
            $verified = $this->firebaseAuth->verifyToken($token);
            $uid = $verified->claims()->get('sub');
            $email = $verified->claims()->get('email');

            // Check if user exists in admins collection
            $admin = $this->firestore->find('admins', $uid);

            if (! $admin || ($admin['isActive'] ?? true) === false) {
                Log::warning("Login attempt for non-admin user: {$email}");

                return back()
                    ->withErrors(['email' => 'You do not have admin access.'])
                    ->withInput($request->except('password'));
            }

            app(AdminFirebaseSession::class)->logIn($request, $token, $uid, [
                'admin_email' => $email,
                'admin_name' => $admin['name'] ?? '',
                'is_super_admin' => $admin['isSuperAdmin'] ?? false,
            ]);

            // Log successful login

            return redirect('/admin/index')->with('success', 'Welcome back!');

        } catch (\Exception $e) {
            Log::error('Admin authentication error: '.$e->getMessage());

            return back()
                ->withErrors(['email' => 'Authentication failed. Please try again.'])
                ->withInput($request->except('password'));
        }
    }

    /**
     * Authenticate via Firebase token (for API calls)
     */
    public function authenticateToken(Request $request)
    {
        try {
            $token = $request->input('token');

            if (! $token) {
                return response()->json(['error' => 'No token provided'], 401);
            }

            // Verify token
            $verified = $this->firebaseAuth->verifyToken($token);
            $uid = $verified->claims()->get('sub');

            // Check if admin exists and is active
            $admin = $this->firestore->find('admins', $uid);

            if (! $admin || ($admin['isActive'] ?? false) === false) {
                return response()->json(['error' => 'Admin account not found or inactive'], 403);
            }

            app(AdminFirebaseSession::class)->logIn($request, $token, $uid, [
                'admin_email' => $verified->claims()->get('email'),
                'admin_name' => $admin['name'] ?? '',
                'is_super_admin' => $admin['isSuperAdmin'] ?? false,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Authentication successful',
                'admin' => [
                    'uid' => $uid,
                    'email' => $admin['email'] ?? '',
                    'name' => $admin['name'] ?? '',
                    'permissions' => $admin['permissions'] ?? [],
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('Token authentication error: '.$e->getMessage());

            return response()->json(['error' => 'Invalid token'], 401);
        }
    }

    /**
     * Logout admin
     */
    public function logout(Request $request)
    {
        $adminEmail = session('admin_email');

        app(AdminFirebaseSession::class)->logOut($request);

        if ($adminEmail) {
            Log::info("Admin logout: {$adminEmail}");
        }

        return redirect('/admin/login')->with('success', 'Logged out successfully.');
    }

    public function profile()
    {
        return view('admin.profile');
    }

    public function changePassword(Request $request)
    {
        $request->validate([
            'current_password' => 'required|string',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $uid = session('admin_uid');
        $email = session('admin_email');

        if (! $uid || ! $email) {
            return back()->withErrors(['current_password' => 'Session expired. Please log in again.']);
        }

        if (! $this->firebaseAuth->verifyPassword($email, $request->current_password)) {
            return back()->withErrors(['current_password' => 'Current password is incorrect.']);
        }

        try {
            $this->firebaseAuth->updatePassword($uid, $request->password);
        } catch (\Throwable $e) {
            Log::error('Admin password change failed: '.$e->getMessage());

            return back()->withErrors(['password' => 'Failed to update password. Please try again.']);
        }

        return back()->with('success', 'Password updated successfully.');
    }

    /**
     * Get current admin info
     */
    public function getCurrentAdmin()
    {
        if (! session('admin_uid')) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        return response()->json([
            'uid' => session('admin_uid'),
            'email' => session('admin_email'),
            'name' => session('admin_name'),
            'isSuperAdmin' => session('is_super_admin', false),
        ]);
    }
}
