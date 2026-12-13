<?php

declare(strict_types=1);

namespace Bithug\Api;

use Bithug\Auth\AppJwtFactory;
use Bithug\Exceptions\TokenExchangeException;
use Http\Discovery\Psr17FactoryDiscovery;
use Http\Discovery\Psr18ClientDiscovery;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;

/**
 * The handful of GitHub endpoints that authenticate as the app itself (JWT),
 * not as an installation: reading the app's own metadata and listing where it
 * is installed. This is what turns the install id from URL-spelunking into a
 * labelled list.
 */
final class AppClient
{
    private ClientInterface $http;

    private RequestFactoryInterface $requestFactory;

    public function __construct(
        private readonly AppJwtFactory $jwt,
        private readonly string $apiUrl = 'https://api.github.com',
        ?ClientInterface $http = null,
        ?RequestFactoryInterface $requestFactory = null,
    ) {
        $this->http = $http ?? Psr18ClientDiscovery::find();
        $this->requestFactory = $requestFactory ?? Psr17FactoryDiscovery::findRequestFactory();
    }

    /**
     * The authenticated app's own metadata (GET /app). A 200 here proves the
     * app id and private key line up.
     *
     * @return array<string, mixed>
     */
    public function app(): array
    {
        return $this->get('/app');
    }

    /**
     * Every installation of this app (GET /app/installations), each with its
     * id and the account it belongs to.
     *
     * @return list<array<string, mixed>>
     */
    public function installations(): array
    {
        /** @var list<array<string, mixed>> $installations */
        $installations = $this->get('/app/installations');

        return $installations;
    }

    /**
     * @return array<string, mixed>
     */
    private function get(string $path): array
    {
        $request = $this->requestFactory
            ->createRequest('GET', rtrim($this->apiUrl, '/').$path)
            ->withHeader('Authorization', 'Bearer '.$this->jwt->make(time()))
            ->withHeader('Accept', 'application/vnd.github+json')
            ->withHeader('X-GitHub-Api-Version', '2022-11-28');

        $response = $this->http->sendRequest($request);
        $status = $response->getStatusCode();
        $body = (string) $response->getBody();

        if ($status < 200 || $status >= 300) {
            throw new TokenExchangeException(sprintf(
                'GitHub rejected %s (HTTP %d): %s',
                $path,
                $status,
                $body,
            ));
        }

        /** @var array<string, mixed>|null $data */
        $data = json_decode($body, true);

        return is_array($data) ? $data : [];
    }
}
