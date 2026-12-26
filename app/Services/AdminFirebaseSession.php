<?php

namespace App\Services;

use Illuminate\Http\Request;

/**
 * The admin panel's login: the same Firebase session cookie mechanism as the
 * site's FirebaseSession, under its own cookie and session keys. An admin
 * login therefore never shows as logged in on the public site, and the same
 * browser can be logged in to the admin panel and, as a doctor or patient,
 * to the site at the same time.
 *
 * Whether the uid really is an active admin is checked by
 * AdminAuthMiddleware on every admin request.
 */
class AdminFirebaseSession extends FirebaseSession
{
    public const COOKIE = 'prigina_admin_auth';

    protected const UID_KEY = 'admin_uid';

    protected const ROLE_KEY = 'admin_role';

    protected const HASH_KEY = 'admin_cookie_hash';

    protected const SESSION_KEYS = [
        'admin_uid', 'admin_role', 'admin_email', 'admin_name', 'is_super_admin', 'admin_cookie_hash',
    ];

    protected const ROLES = ['admin'];

    protected function role(string $uid, mixed $claimRole, Request $request): string|false|null
    {
        return 'admin';
    }
}
