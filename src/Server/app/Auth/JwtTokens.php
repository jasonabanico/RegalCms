<?php

namespace App\Auth;

use App\Models\User;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** Issues and reads the bearer tokens the admin sends. HS256, as RedGraniteCms used. */
final class JwtTokens
{
    public function issue(User $user): string
    {
        $now = time();

        return JWT::encode([
            'iss' => config('jwt.issuer'),
            'aud' => config('jwt.audience'),
            'sub' => (string) $user->getAuthIdentifier(),
            'email' => $user->email,
            'jti' => (string) Str::uuid(),
            'iat' => $now,
            'nbf' => $now,
            'exp' => $now + config('jwt.ttl_hours') * 3600,
        ], self::key(), 'HS256');
    }

    /** Returns the user id the token names, or null if the token is not valid. */
    public function userId(string $token): ?string
    {
        try {
            $claims = JWT::decode($token, new Key(self::key(), 'HS256'));
        } catch (Throwable) {
            return null;
        }
        if (($claims->iss ?? null) !== config('jwt.issuer') || ($claims->aud ?? null) !== config('jwt.audience')) {
            return null;
        }

        return isset($claims->sub) ? (string) $claims->sub : null;
    }

    private static function key(): string
    {
        $key = config('jwt.key');
        if (! is_string($key) || strlen($key) < 32) {
            throw new RuntimeException('JWT_KEY is not configured. Set it to at least 32 characters.');
        }

        return $key;
    }
}
