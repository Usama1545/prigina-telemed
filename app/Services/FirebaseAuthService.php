<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Kreait\Firebase\Auth;
use Kreait\Firebase\Factory;
use Lcobucci\JWT\UnencryptedToken;
use Symfony\Component\Cache\Adapter\Psr16Adapter;

class FirebaseAuthService
{
    protected Auth $auth;

    public function __construct()
    {
        $factory = (new Factory)
            ->withServiceAccount(storage_path('app/firebase/firebase_credentials.json'))
            // Google's signing keys, cached across requests instead of
            // fetched again by every request that checks a token.
            ->withVerifierCache(new Psr16Adapter(Cache::store()));

        $this->auth = $factory->createAuth();
    }

    public function verifyToken($idToken)
    {
        // 60s leeway: a server clock slightly behind Google's would otherwise
        // reject freshly issued tokens as "issued in the future".
        return $this->auth->verifyIdToken($idToken, false, 60);
    }

    public function createSessionCookie(string $idToken, int $ttlSeconds): string
    {
        return $this->auth->createSessionCookie($idToken, $ttlSeconds);
    }

    public function verifySessionCookie(string $cookie, bool $checkRevoked = false, ?int $leewaySeconds = null): UnencryptedToken
    {
        return $this->auth->verifySessionCookie($cookie, $checkRevoked, $leewaySeconds);
    }

    public function setCustomClaims($uid, $claims)
    {
        return $this->auth->setCustomUserClaims($uid, $claims);
    }

    public function deleteUser(string $uid): void
    {
        $this->auth->deleteUser($uid);
    }

    public function disableUser(string $uid): void
    {
        $this->auth->disableUser($uid);
    }

    public function revokeRefreshTokens(string $uid): void
    {
        $this->auth->revokeRefreshTokens($uid);
    }

    public function sendPasswordResetLink(string $email): void
    {
        $this->auth->sendPasswordResetLink($email);
    }

    public function getPasswordResetLink(string $email): string
    {
        return $this->auth->getPasswordResetLink($email);
    }

    public function sendEmailVerification(string $email): void
    {
        $this->auth->sendEmailVerificationLink($email);
    }

    public function getEmailVerificationLink(string $email): string
    {
        return $this->auth->getEmailVerificationLink($email);
    }

    public function verifyPassword(string $email, string $password): bool
    {
        $response = Http::post(
            'https://identitytoolkit.googleapis.com/v1/accounts:signInWithPassword?key=' . config('services.firebase.api_key'),
            [
                'email'             => $email,
                'password'          => $password,
                'returnSecureToken' => false,
            ]
        );

        return $response->successful();
    }

    public function updatePassword(string $uid, string $newPassword): void
    {
        $this->auth->changeUserPassword($uid, $newPassword);
    }

    public function createUser(array $data)
    {
        try {

            $user = $this->auth->createUser([
                'email' => $data['email'],
                'password' => $data['password'],
                'displayName' => $data['name'] ?? null,
                'emailVerified' => $data['emailVerified'] ?? false,
                'disabled' => false,
            ]);

            if (!empty($data['claims'])) {
                $this->auth->setCustomUserClaims(
                    $user->uid,
                    $data['claims']
                );
            }

            return [
                'success' => true,
                'uid' => $user->uid,
                'user' => $user,
            ];

        } catch (\Throwable $e) {

            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }
}
