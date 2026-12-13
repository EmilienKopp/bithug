<?php

declare(strict_types=1);

namespace Bithug\Manifest;

use Bithug\Exceptions\TokenExchangeException;
use Http\Discovery\Psr17FactoryDiscovery;
use Http\Discovery\Psr18ClientDiscovery;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;

/**
 * Exchanges the temporary code GitHub hands back after the manifest round trip
 * for the real app credentials, via POST /app-manifests/{code}/conversions.
 * The code is single-use and expires in one hour.
 */
final class ManifestConverter
{
    private ClientInterface $http;

    private RequestFactoryInterface $requestFactory;

    public function __construct(
        private readonly string $apiUrl = 'https://api.github.com',
        ?ClientInterface $http = null,
        ?RequestFactoryInterface $requestFactory = null,
    ) {
        $this->http = $http ?? Psr18ClientDiscovery::find();
        $this->requestFactory = $requestFactory ?? Psr17FactoryDiscovery::findRequestFactory();
    }

    public function convert(string $code): AppCredentials
    {
        $request = $this->requestFactory
            ->createRequest('POST', sprintf(
                '%s/app-manifests/%s/conversions',
                rtrim($this->apiUrl, '/'),
                rawurlencode($code),
            ))
            ->withHeader('Accept', 'application/vnd.github+json')
            ->withHeader('X-GitHub-Api-Version', '2022-11-28');

        $response = $this->http->sendRequest($request);
        $status = $response->getStatusCode();
        $body = (string) $response->getBody();

        if ($status < 200 || $status >= 300) {
            throw new TokenExchangeException(sprintf(
                'GitHub rejected the manifest conversion (HTTP %d): %s',
                $status,
                $body,
            ));
        }

        /** @var array<string, mixed>|null $data */
        $data = json_decode($body, true);

        if (! is_array($data) || empty($data['id']) || empty($data['pem'])) {
            throw new TokenExchangeException(
                'GitHub returned a manifest conversion response bithug could not parse.'
            );
        }

        return AppCredentials::fromArray($data);
    }
}
