<?php

namespace App\Services;

use Firebase\JWT\JWT;
use Firebase\JWT\JWK;
use Illuminate\Support\Facades\Http;
use stdClass;
use UnexpectedValueException;

class GoogleIdTokenVerifier
{
    private const JWKS_URI = 'https://www.googleapis.com/oauth2/v3/certs';

    /**
     * @throws UnexpectedValueException|\Firebase\JWT\ExpiredException|\Firebase\JWT\SignatureInvalidException
     */
    public function verify(string $idToken): stdClass
    {
        $clientId = (string) config('services.google.client_id');
        if ($clientId === '') {
            throw new UnexpectedValueException('Google OAuth is not configured.');
        }

        $jwksResponse = Http::timeout(10)->get(self::JWKS_URI);
        if (! $jwksResponse->successful()) {
            throw new UnexpectedValueException('Could not load Google signing keys.');
        }

        /** @var array<string, mixed> $jwks */
        $jwks = $jwksResponse->json();
        $keys = JWK::parseKeySet($jwks);

        JWT::$leeway = 120;

        /** @var stdClass $payload */
        $payload = JWT::decode($idToken, $keys);

        $iss = (string) ($payload->iss ?? '');
        if (! in_array($iss, ['https://accounts.google.com', 'accounts.google.com'], true)) {
            throw new UnexpectedValueException('Invalid token issuer.');
        }

        $aud = $payload->aud ?? null;
        $audMatch = $aud === $clientId || (is_array($aud) && in_array($clientId, $aud, true));
        if (! $audMatch) {
            throw new UnexpectedValueException('Invalid token audience.');
        }

        if (empty($payload->email) || ! filter_var((string) $payload->email, FILTER_VALIDATE_EMAIL)) {
            throw new UnexpectedValueException('Google account email is missing.');
        }

        if (isset($payload->email_verified) && $payload->email_verified === false) {
            throw new UnexpectedValueException('Google email is not verified.');
        }

        if (empty($payload->sub)) {
            throw new UnexpectedValueException('Google subject is missing.');
        }

        return $payload;
    }
}
