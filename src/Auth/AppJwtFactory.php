<?php

declare(strict_types=1);

namespace Bithug\Auth;

use Bithug\Exceptions\MissingCredentialsException;
use Firebase\JWT\JWT;

/**
 * Signs the short-lived RS256 JWT that authenticates as the GitHub App itself.
 * This is the credential you exchange for an installation token; it is never
 * sent to the REST API directly beyond the /app endpoints.
 */
class AppJwtFactory
{
    /**
     * @param  int|string|null  $appId
     * @param  string|null  $privateKey  PEM contents or an absolute path to the .pem file
     */
    public function __construct(
        private readonly int|string|null $appId,
        private readonly ?string $privateKey,
    ) {
    }

    public function make(int $now): string
    {
        if (empty($this->appId) || empty($this->privateKey)) {
            throw new MissingCredentialsException(
                'A GitHub App id and private key are required to mint an app JWT.'
            );
        }

        $payload = [
            // Backdate 60s to tolerate clock drift between us and GitHub.
            'iat' => $now - 60,
            // GitHub rejects anything over 10 minutes; stay under with headroom.
            'exp' => $now + 540,
            'iss' => (string) $this->appId,
        ];

        return JWT::encode($payload, $this->resolveKey(), 'RS256');
    }

    private function resolveKey(): string
    {
        $key = $this->privateKey;

        // Keys pasted into .env arrive with escaped newlines; a PEM both starts
        // with -----BEGIN and carries these, so unescape before anything else.
        if (str_contains($key, '\n')) {
            $key = str_replace('\n', "\n", $key);
        }

        if (str_starts_with($key, '-----BEGIN')) {
            return $key;
        }

        if (is_file($key)) {
            return (string) file_get_contents($key);
        }

        throw new MissingCredentialsException(
            'BITHUG_PRIVATE_KEY is neither a PEM key nor a readable file path.'
        );
    }
}
