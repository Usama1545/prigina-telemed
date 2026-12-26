<?php

namespace Tests\Feature;

use App\Services\AdminFirebaseSession;
use App\Services\FirebaseAuthService;
use App\Services\FirebaseSession;
use App\Services\FirestoreService;
use Lcobucci\JWT\Token\DataSet;
use Lcobucci\JWT\Token\Plain;
use Lcobucci\JWT\Token\Signature;
use Tests\TestCase;

/**
 * The admin panel and the site keep separate logins, so one browser can be
 * logged in to both, and an admin login never counts as a site login.
 *
 * Firebase is faked: a session cookie is "cookie:<uid>".
 */
class SeparateAdminLoginTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $records = [
            'admins' => ['adm1' => ['name' => 'Admin One', 'isActive' => true]],
            'doctors' => ['doc1' => ['name' => 'Doctor One']],
            'patients' => [],
        ];

        $firestore = $this->createMock(FirestoreService::class);
        $firestore->method('find')->willReturnCallback(
            fn ($collection, $id) => $records[$collection][$id] ?? null
        );
        $this->app->instance(FirestoreService::class, $firestore);

        $token = fn (string $uid) => new Plain(
            new DataSet(['alg' => 'none'], ''),
            new DataSet(['sub' => $uid, 'email' => "$uid@example.com", 'exp' => time() + 3600], ''),
            new Signature('', ''),
        );

        $auth = $this->createMock(FirebaseAuthService::class);
        $auth->method('createSessionCookie')->willReturnCallback(fn ($idToken) => 'cookie:'.$idToken);
        $auth->method('verifySessionCookie')->willReturnCallback(
            fn ($cookie) => $token(substr($cookie, strlen('cookie:')))
        );
        $auth->method('verifyToken')->willReturnCallback(fn ($idToken) => $token($idToken));
        $this->app->instance(FirebaseAuthService::class, $auth);
    }

    public function test_admin_login_sets_only_the_admin_cookie(): void
    {
        $response = $this->post('/admin/login', [
            'email' => 'adm1@example.com',
            'password' => 'secret123',
            'firebase_token' => 'adm1',
        ]);

        $response->assertRedirect('/admin/index');
        $response->assertCookie(AdminFirebaseSession::COOKIE, 'cookie:adm1');
        $response->assertCookieMissing(FirebaseSession::COOKIE);
    }

    public function test_admin_login_is_not_a_site_login(): void
    {
        $this->withCookie(AdminFirebaseSession::COOKIE, 'cookie:adm1')
            ->withCredentials()->getJson('/auth/status')
            ->assertJson(['authenticated' => false]);

        $this->app->forgetScopedInstances();

        $this->withCookie(AdminFirebaseSession::COOKIE, 'cookie:adm1')
            ->get('/dashboard')
            ->assertRedirect('/login');
    }

    public function test_admin_and_doctor_logged_in_together(): void
    {
        $cookies = [
            AdminFirebaseSession::COOKIE => 'cookie:adm1',
            FirebaseSession::COOKIE => 'cookie:doc1',
        ];

        $this->withCookies($cookies)
            ->withCredentials()->getJson('/admin/current-admin')
            ->assertOk()
            ->assertJson(['uid' => 'adm1', 'name' => 'Admin One']);

        $this->app->forgetScopedInstances();

        $this->withCookies($cookies)
            ->withCredentials()->getJson('/auth/status')
            ->assertJson(['authenticated' => true, 'uid' => 'doc1', 'role' => 'doctor']);
    }

    public function test_admin_logout_keeps_the_site_login(): void
    {
        $response = $this->withCookies([
            AdminFirebaseSession::COOKIE => 'cookie:adm1',
            FirebaseSession::COOKIE => 'cookie:doc1',
        ])->get('/admin/logout');

        $response->assertRedirect('/admin/login');
        $response->assertCookieExpired(AdminFirebaseSession::COOKIE);
        $response->assertCookieMissing(FirebaseSession::COOKIE);
    }

    public function test_site_cookie_alone_does_not_open_admin(): void
    {
        $this->withCookie(FirebaseSession::COOKIE, 'cookie:adm1')
            ->get('/admin/current-admin')
            ->assertRedirect('/admin/login');
    }

    public function test_old_admin_login_on_the_site_cookie_is_dropped(): void
    {
        // Before the split, admins logged in on the site's cookie.
        $response = $this->withCookie(FirebaseSession::COOKIE, 'cookie:adm1')
            ->withCredentials()->getJson('/auth/status');

        $response->assertJson(['authenticated' => false]);
        $response->assertCookieExpired(FirebaseSession::COOKIE);
    }
}
