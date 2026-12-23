<?php

namespace App\Support;

/**
 * Where a doctor or patient signed up: the website or the mobile app.
 *
 * The web sign-up forms write register_platform = 'web'. Accounts without the
 * field (made by the mobile app) count as App. A value that isn't a known
 * platform also counts as App, so the admin panel always shows Web or App.
 */
class RegisterPlatform
{
    public const WEB = 'web';

    public const APP = 'app';

    /** The platform stored on a doctor or patient document: 'web' or 'app'. */
    public static function of(array $doc): string
    {
        $value = $doc['register_platform'] ?? null;
        $value = is_string($value) ? strtolower(trim($value)) : '';

        return $value === self::WEB ? self::WEB : self::APP;
    }

    /** The label shown in the admin panel: 'Web' or 'App'. */
    public static function label(array $doc): string
    {
        return self::of($doc) === self::WEB ? 'Web' : 'App';
    }
}
