<?php

declare(strict_types=1);

namespace Bithug\Discussions;

use Http\Discovery\Psr17FactoryDiscovery;
use Http\Discovery\Psr18ClientDiscovery;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use RuntimeException;

/**
 * A thin GitHub GraphQL caller over PSR-18. Shared by the read client and the
 * sync mutations so the transport (auth, headers, error handling) lives once.
 */
final class GraphQL
{
    private ClientInterface $http;

    private RequestFactoryInterface $requestFactory;

    private StreamFactoryInterface $streamFactory;

    public function __construct(
        private readonly string $token,
        private readonly string $apiUrl = 'https://api.github.com',
        ?ClientInterface $http = null,
        ?RequestFactoryInterface $requestFactory = null,
        ?StreamFactoryInterface $streamFactory = null,
    ) {
        $this->http = $http ?? Psr18ClientDiscovery::find();
        $this->requestFactory = $requestFactory ?? Psr17FactoryDiscovery::findRequestFactory();
        $this->streamFactory = $streamFactory ?? Psr17FactoryDiscovery::findStreamFactory();
    }

    /**
     * Run a query/mutation and return its `data` object.
     *
     * @param  array<string, mixed>  $variables
     * @return array<string, mixed>
     */
    public function run(string $query, array $variables): array
    {
        $payload = json_encode(['query' => $query, 'variables' => $variables], JSON_THROW_ON_ERROR);

        $request = $this->requestFactory
            ->createRequest('POST', rtrim($this->apiUrl, '/').'/graphql')
            ->withHeader('Authorization', 'Bearer '.$this->token)
            ->withHeader('Accept', 'application/vnd.github+json')
            ->withHeader('User-Agent', 'bithug')
            ->withHeader('Content-Type', 'application/json')
            ->withBody($this->streamFactory->createStream($payload));

        $response = $this->http->sendRequest($request);
        $status = $response->getStatusCode();
        $body = (string) $response->getBody();

        if ($status < 200 || $status >= 300) {
            throw new RuntimeException(sprintf('GitHub GraphQL rejected the request (HTTP %d): %s', $status, $body));
        }

        /** @var array<string, mixed>|null $data */
        $data = json_decode($body, true);
        if (! is_array($data)) {
            throw new RuntimeException('GitHub GraphQL returned an unreadable response.');
        }
        if (isset($data['errors']) && is_array($data['errors']) && $data['errors'] !== []) {
            $first = $data['errors'][0] ?? [];
            $message = is_array($first) ? (string) ($first['message'] ?? 'unknown error') : 'unknown error';
            throw new RuntimeException('GitHub GraphQL error: '.$message);
        }

        /** @var array<string, mixed> $payloadData */
        $payloadData = is_array($data['data'] ?? null) ? $data['data'] : [];

        return $payloadData;
    }
}
