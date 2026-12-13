<?php

declare(strict_types=1);

namespace Bithug\Auth;

use Bithug\Contracts\TokenProvider;
use Bithug\Exceptions\MissingCredentialsException;
use Bithug\Exceptions\TokenExchangeException;
use Http\Discovery\Psr17FactoryDiscovery;
use Http\Discovery\Psr18ClientDiscovery;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\SimpleCache\CacheInterface;

/**
 * Mints, caches, and refreshes GitHub App installation tokens behind the
 * TokenProvider contract. The app JWT is signed locally and exchanged for a
 * ~1h installation token, which is cached until just before it expires.
 */
class InstallationTokenProvider implements TokenProvider
{
    private ClientInterface $http;

    private RequestFactoryInterface $requestFactory;

    public function __construct(
        private readonly AppJwtFactory $jwt,
        private readonly CacheInterface $cache,
        private readonly int|string|null $installationId,
        private readonly string $apiUrl = 'https://api.github.com',
        private readonly string $cachePrefix = 'bithug',
        private readonly int $leeway = 60,
        ?ClientInterface $http = null,
        ?RequestFactoryInterface $requestFactory = null,
    ) {
        $this->http = $http ?? Psr18ClientDiscovery::find();
        $this->requestFactory = $requestFactory ?? Psr17FactoryDiscovery::findRequestFactory();
    }

    public function token(): ?string
    {
        if (empty($this->installationId)) {
            throw new MissingCredentialsException(
                'A GitHub App installation id is required. Run bithug:install to find it.'
            );
        }

        $cached = $this->cache->get($this->cacheKey());

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        return $this->exchange();
    }

    private function exchange(): string
    {
        $now = time();

        $request = $this->requestFactory
            ->createRequest('POST', sprintf(
                '%s/app/installations/%s/access_tokens',
                rtrim($this->apiUrl, '/'),
                $this->installationId,
            ))
            ->withHeader('Authorization', 'Bearer '.$this->jwt->make($now))
            ->withHeader('Accept', 'application/vnd.github+json')
            ->withHeader('X-GitHub-Api-Version', '2022-11-28');

        $response = $this->http->sendRequest($request);
        $status = $response->getStatusCode();
        $body = (string) $response->getBody();

        if ($status < 200 || $status >= 300) {
            throw new TokenExchangeException(sprintf(
                'GitHub rejected the installation token exchange (HTTP %d): %s',
                $status,
                $body,
            ));
        }

        /** @var array{token?: mixed, expires_at?: mixed} $data */
        $data = json_decode($body, true) ?: [];
        $token = $data['token'] ?? null;
        $expiresAt = isset($data['expires_at']) ? strtotime((string) $data['expires_at']) : false;

        if (! is_string($token) || $token === '' || $expiresAt === false) {
            throw new TokenExchangeException(
                'GitHub returned a token response bithug could not parse.'
            );
        }

        $ttl = $expiresAt - $now - $this->leeway;
        $this->cache->set($this->cacheKey(), $token, max($ttl, 1));

        return $token;
    }

    private function cacheKey(): string
    {
        return sprintf('%s:installation:%s:token', $this->cachePrefix, $this->installationId);
    }
}
