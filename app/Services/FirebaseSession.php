<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Exception\Auth\FailedToVerifySessionCookie;
use Kreait\Firebase\Exception\Auth\RevokedSessionCookie;
use Kreait\Firebase\Exception\Auth\UserNotFound;
use Throwable;

/**
 * Login state for the site and admin, held in a Firebase session cookie.
 *
 * Firebase signs the cookie and it lasts up to 14 days, so nothing about a
 * login lives only on the server: losing the Laravel session (expiry, a
 * deploy, another server) no longer logs anyone out. The session keeps a
 * copy of the uid and role so the many session('auth_uid') reads still work;
 * resolve() rebuilds that copy from the cookie, or clears it when the cookie
 * is gone, on every web request.
 *
 * This class is the site login (patients and doctors). The admin panel has
 * its own cookie and session keys (AdminFirebaseSession), so one browser can
 * be logged in to both at once, even as different accounts, and an admin
 * login never shows as a site login.
 */
class FirebaseSession
{
    public const COOKIE = 'prigina_auth';

    /** Session key holding the logged-in uid. */
    protected const UID_KEY = 'auth_uid';

    /** Session key holding the role. */
    protected const ROLE_KEY = 'auth_role';

    /** Session key holding the hash of the last cookie that verified. */
    protected const HASH_KEY = 'auth_cookie_hash';

    /** Firebase's maximum session cookie lifetime. */
    public const TTL_SECONDS = 14 * 24 * 60 * 60;

    /** Tolerates a server clock a little off Google's. */
    private const LEEWAY_SECONDS = 60;

    /** How long a passed revocation check is trusted for one cookie. */
    private const REVOCATION_CHECK_SECONDS = 300;

    /** Session keys that describe who is logged in. */
    protected const SESSION_KEYS = [
        'auth_uid', 'auth_role', 'auth_user', 'auth_email', 'auth_cookie_hash',
        'firebase_user',
        // Left over from token-in-session logins.
        'firebase_token', 'firebase_refresh_token',
    ];

    /** Roles this login may hold. */
    protected const ROLES = ['patient', 'doctor'];

    private bool $resolved = false;

    /** @var array{uid: string, role: string, email: ?string, expires_at: int}|null */
    private ?array $state = null;

    public function __construct(private FirebaseAuthService $auth) {}

    /**
     * Who the request's cookie belongs to, or null for a guest. Worked out
     * once per request.
     *
     * @return array{uid: string, role: string, email: ?string, expires_at: int}|null
     */
    public function resolve(Request $request): ?array
    {
        if ($this->resolved) {
            return $this->state;
        }

        if (! $request->hasSession()) {
            return null; // console, queue, or the stateless api group
        }

        $this->resolved = true;
        $cookie = $request->cookie(static::COOKIE);

        if (! is_string($cookie) || $cookie === '') {
            $this->clearSession($request);

            return $this->state = null;
        }

        $claims = $this->verify($cookie, $request);

        if (! $claims) {
            $this->signOut($request);

            return $this->state = null;
        }

        $session = $request->session();
        $uid = $claims['sub'];

        if ($session->get(static::UID_KEY) !== $uid) {
            $this->clearSession($request);
        }

        $role = $this->role($uid, $claims['role'] ?? null, $request);

        if ($role === false) {
            // The account holds none of this login's roles (e.g. an admin
            // cookie left from before the admin panel had its own): drop it.
            $this->signOut($request);

            return $this->state = null;
        }

        if (! $role) {
            $this->clearSession($request);

            return $this->state = null;
        }

        $session->put([static::UID_KEY => $uid, static::ROLE_KEY => $role]);

        return $this->state = [
            'uid' => $uid,
            'role' => $role,
            'email' => $claims['email'] ?? null,
            'expires_at' => (int) $claims['exp'],
        ];
    }

    /**
     * Whether the cookie is still honoured by Firebase: not revoked (password
     * change, account deleted or disabled by us) and its user still exists.
     * Costs a Firebase call, so a pass is cached for a few minutes. A failed
     * call to Firebase counts as a pass: resolve() has already checked the
     * signature, and a network problem must not log people out.
     */
    public function stillValid(Request $request): bool
    {
        $cookie = $request->cookie(static::COOKIE);

        if (! is_string($cookie) || $cookie === '') {
            return false;
        }

        $cacheKey = 'firebase_session_ok:'.hash('sha256', $cookie);

        if (Cache::get($cacheKey)) {
            return true;
        }

        try {
            $this->auth->verifySessionCookie($cookie, true, self::LEEWAY_SECONDS);
        } catch (RevokedSessionCookie) {
            return false;
        } catch (FailedToVerifySessionCookie $e) {
            if ($e->getPrevious() instanceof UserNotFound) {
                return false;
            }

            Log::warning('Firebase session revocation check failed: '.$e->getMessage());

            return true;
        } catch (Throwable $e) {
            Log::warning('Firebase session revocation check failed: '.$e->getMessage());

            return true;
        }

        Cache::put($cacheKey, true, self::REVOCATION_CHECK_SECONDS);

        return true;
    }

    /**
     * Logs in with a fresh Firebase ID token: swaps it for a session cookie
     * and sets the session keys given. Throws if Firebase refuses the token.
     */
    public function logIn(Request $request, string $idToken, string $uid, array $sessionData): void
    {
        if (! $request->hasSession()) {
            throw new \RuntimeException('Logging in needs a web (session) route.');
        }

        $cookie = $this->auth->createSessionCookie($idToken, self::TTL_SECONDS);

        // A new identity gets a new session id (session fixation). Renewing
        // the same user's cookie keeps the id, so requests already in flight
        // from other tabs aren't cut off.
        if ($request->session()->get(static::UID_KEY) !== $uid) {
            $this->clearSession($request);
            $request->session()->regenerate();
        }

        $request->session()->put(array_merge($sessionData, [static::UID_KEY => $uid]));

        Cookie::queue(Cookie::make(static::COOKIE, $cookie, self::TTL_SECONDS / 60));

        $this->resolved = false;
        $this->state = null;
    }

    /** Drops the cookie and the login keys, keeping the rest of the session. */
    public function signOut(Request $request): void
    {
        Cookie::queue(Cookie::forget(static::COOKIE));
        $this->clearSession($request);
        $this->state = null;
    }

    /**
     * Full logout: drops the cookie and this login's keys under a new session
     * id. The other login (site or admin) in the same browser is kept.
     */
    public function logOut(Request $request): void
    {
        Cookie::queue(Cookie::forget(static::COOKIE));

        if ($request->hasSession()) {
            $this->clearSession($request);
            $request->session()->regenerate();
            $request->session()->regenerateToken();
        }

        $this->resolved = true;
        $this->state = null;
    }

    /**
     * The cookie's claims, or null when it is invalid or expired.
     *
     * If verification fails for a cookie this session has already verified,
     * and that cookie hasn't expired, the failure is Firebase's (fetching its
     * signing keys) rather than the cookie's, so the cookie is still trusted.
     */
    private function verify(string $cookie, Request $request): ?array
    {
        $hash = hash('sha256', $cookie);

        try {
            // The JWT library gives date claims (exp, iat, nbf) as
            // DateTimeImmutable; use Unix timestamps, as in the raw payload.
            $claims = array_map(
                fn ($value) => $value instanceof \DateTimeInterface ? $value->getTimestamp() : $value,
                $this->auth
                    ->verifySessionCookie($cookie, false, self::LEEWAY_SECONDS)
                    ->claims()
                    ->all()
            );

            $request->session()->put(static::HASH_KEY, $hash);

            return $claims;
        } catch (Throwable $e) {
            $claims = $this->unverifiedClaims($cookie);
            $known = hash_equals((string) $request->session()->get(static::HASH_KEY), $hash);

            if ($known && $claims && ($claims['exp'] ?? 0) > time()) {
                Log::warning('Firebase session cookie check failed, using last good check: '.$e->getMessage());

                return $claims;
            }

            return null;
        }
    }

    /**
     * The uid's role for this login: a role, false when the account has none
     * of this login's roles, or null when that couldn't be checked.
     */
    protected function role(string $uid, mixed $claimRole, Request $request): string|false|null
    {
        $sessionRole = $request->session()->get(static::ROLE_KEY);

        if (in_array($sessionRole, static::ROLES, true)) {
            return $sessionRole; // set by a login or an earlier request for this uid
        }

        if (in_array($claimRole, static::ROLES, true)) {
            return $claimRole;
        }

        try {
            $firestore = app(FirestoreService::class);

            foreach (['patients' => 'patient', 'doctors' => 'doctor'] as $collection => $role) {
                if ($firestore->find($collection, $uid)) {
                    return $role;
                }
            }

            return false;
        } catch (Throwable $e) {
            Log::warning('Firebase session role lookup failed: '.$e->getMessage());
        }

        return null;
    }

    private function unverifiedClaims(string $jwt): ?array
    {
        $parts = explode('.', $jwt);

        if (count($parts) !== 3) {
            return null;
        }

        $json = base64_decode(strtr($parts[1], '-_', '+/'), true);
        $claims = $json === false ? null : json_decode($json, true);

        return is_array($claims) && is_string($claims['sub'] ?? null) ? $claims : null;
    }

    protected function clearSession(Request $request): void
    {
        if ($request->hasSession()) {
            $request->session()->forget(static::SESSION_KEYS);
        }
    }
}
