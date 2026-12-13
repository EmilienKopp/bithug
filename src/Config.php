<?php

declare(strict_types=1);

namespace Bithug;

/**
 * Plain, framework-agnostic configuration for bithug. A Laravel bridge (later)
 * will build one of these from config/env; for now callers pass values directly
 * or via fromArray().
 */
final class Config
{
    public function __construct(
        public readonly string $auth = 'installation',
        public readonly int|string|null $appId = null,
        public readonly ?string $privateKey = null,
        public readonly int|string|null $installationId = null,
        public readonly ?string $pat = null,
        public readonly string $apiUrl = 'https://api.github.com',
        public readonly string $cachePrefix = 'bithug',
        public readonly int $leeway = 60,
    ) {
    }

    public static function fromEnv(): self
    {
        $env = static fn (string $key): ?string => (($v = getenv($key)) === false || $v === '') ? null : $v;

        return new self(
            auth: $env('BITHUG_AUTH') ?? 'installation',
            appId: $env('BITHUG_APP_ID'),
            privateKey: $env('BITHUG_PRIVATE_KEY'),
            installationId: $env('BITHUG_INSTALLATION_ID'),
            pat: $env('BITHUG_TOKEN'),
            apiUrl: $env('BITHUG_API_URL') ?? 'https://api.github.com',
            cachePrefix: $env('BITHUG_CACHE_PREFIX') ?? 'bithug',
            leeway: (int) ($env('BITHUG_CACHE_LEEWAY') ?? 60),
        );
    }

    /**
     * @param  array<string, mixed>  $config
     */
    public static function fromArray(array $config): self
    {
        $app = (array) ($config['app'] ?? []);
        $cache = (array) ($config['cache'] ?? []);

        return new self(
            auth: (string) ($config['auth'] ?? 'installation'),
            appId: $app['id'] ?? null,
            privateKey: $app['private_key'] ?? null,
            installationId: $app['installation_id'] ?? null,
            pat: $config['pat'] ?? null,
            apiUrl: (string) ($config['api_url'] ?? 'https://api.github.com'),
            cachePrefix: (string) ($cache['prefix'] ?? 'bithug'),
            leeway: (int) ($cache['leeway'] ?? 60),
        );
    }
}
