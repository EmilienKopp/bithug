<?php

declare(strict_types=1);

namespace Bithug\Manifest;

/**
 * Everything GitHub returns when a manifest is converted into a real app: the
 * app id, the private key, the webhook secret, and OAuth client credentials,
 * all in one shot. These are what you persist to .env.
 */
final class AppCredentials
{
    /**
     * @param  array<string, mixed>  $raw  the full conversion response
     */
    public function __construct(
        public readonly int $id,
        public readonly string $slug,
        public readonly string $name,
        public readonly string $pem,
        public readonly ?string $webhookSecret,
        public readonly ?string $clientId,
        public readonly ?string $clientSecret,
        public readonly ?string $htmlUrl,
        public readonly array $raw = [],
    ) {
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (int) ($data['id'] ?? 0),
            slug: (string) ($data['slug'] ?? ''),
            name: (string) ($data['name'] ?? ''),
            pem: (string) ($data['pem'] ?? ''),
            webhookSecret: $data['webhook_secret'] ?? null,
            clientId: $data['client_id'] ?? null,
            clientSecret: $data['client_secret'] ?? null,
            htmlUrl: $data['html_url'] ?? null,
            raw: $data,
        );
    }

    /**
     * The credentials as BITHUG_* env lines, ready to append to .env. The PEM's
     * newlines are escaped so it survives as a single-line value.
     *
     * @return array<string, string>
     */
    public function toEnv(): array
    {
        $env = [
            'BITHUG_APP_ID' => (string) $this->id,
            'BITHUG_PRIVATE_KEY' => str_replace("\n", '\n', trim($this->pem)),
        ];

        if ($this->webhookSecret !== null && $this->webhookSecret !== '') {
            $env['BITHUG_WEBHOOK_SECRET'] = $this->webhookSecret;
        }

        return $env;
    }
}
