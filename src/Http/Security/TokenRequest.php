<?php

namespace Gaksash\Runtime\Security;

/**
 * Prüfung des Tokens einer Anfrage (Query-Parameter token, optional
 * profile), gemeinsam für die Token-Seite und tokenGate().
 *
 * @internal
 */
final class TokenRequest
{
    /**
     * Profil, zu dem der Token gehört, oder null, wenn der Token falsch,
     * abgelaufen oder das Profil ungültig ist.
     *
     * @param array<mixed> $queryParams
     */
    public static function verifiedProfile(
        TokenService $tokens,
        array $queryParams,
        string $token
    ): ?string {
        $profile = (string) ($queryParams['profile'] ?? '');
        if ($profile === '') {
            $profile = $tokens->findProfileForToken($token) ?? '';
        }
        if (
            !TokenService::isValidProfile($profile)
            || !$tokens->verify($profile, $token)
        ) {
            return null;
        }
        return $profile;
    }
}
