<?php

declare(strict_types=1);

namespace Bithug;

use Bithug\Auth\AppJwtFactory;
use Bithug\Auth\InstallationTokenProvider;
use Bithug\Auth\PersonalAccessTokenProvider;
use Bithug\Cache\InMemoryCache;
use Bithug\Contracts\TokenProvider;
use Bithug\Exceptions\MissingCredentialsException;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\SimpleCache\CacheInterface;

/**
 * The entry point. Resolves the configured auth mode into a TokenProvider and
 * exposes the same token() handle, so most callers only ever touch this class.
 */
final class Bithug implements TokenProvider
{
    private ?TokenProvider $provider = null;

    public function __construct(
        private readonly Config $config,
        private readonly ?CacheInterface $cache = null,
        private readonly ?ClientInterface $http = null,
        private readonly ?RequestFactoryInterface $requestFactory = null,
    ) {
    }

    /**
     * @param  array<string, mixed>  $config
     */
    public static function fromArray(
        array $config,
        ?CacheInterface $cache = null,
        ?ClientInterface $http = null,
        ?RequestFactoryInterface $requestFactory = null,
    ): self {
        return new self(Config::fromArray($config), $cache, $http, $requestFactory);
    }

    public function token(): ?string
    {
        return $this->provider()->token();
    }

    public function provider(): TokenProvider
    {
        return $this->provider ??= $this->resolve();
    }

    private function resolve(): TokenProvider
    {
        return match ($this->config->auth) {
            'installation' => new InstallationTokenProvider(
                jwt: new AppJwtFactory($this->config->appId, $this->config->privateKey),
                cache: $this->cache ?? new InMemoryCache(),
                installationId: $this->config->installationId,
                apiUrl: $this->config->apiUrl,
                cachePrefix: $this->config->cachePrefix,
                leeway: $this->config->leeway,
                http: $this->http,
                requestFactory: $this->requestFactory,
            ),
            'pat' => new PersonalAccessTokenProvider($this->config->pat),
            default => throw new MissingCredentialsException(sprintf(
                'Unknown bithug auth mode "%s"; expected "installation" or "pat".',
                $this->config->auth,
            )),
        };
    }
}
