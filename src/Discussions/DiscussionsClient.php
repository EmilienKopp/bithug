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
 * Reads GitHub Discussions over GraphQL (the REST API does not expose them).
 *
 * Page sizes are tuned to stay under GitHub's 500k node-count ceiling:
 * 30 discussions x 100 comments x 50 replies = 150k. Threads larger than a
 * page are reported via {@see Discussion::hiddenComments()} /
 * {@see Comment::hiddenReplies()} rather than silently truncated.
 */
final class DiscussionsClient
{
    private const QUERY = <<<'GRAPHQL'
    query($owner:String!, $repo:String!, $cursor:String) {
      repository(owner:$owner, name:$repo) {
        discussions(first:30, after:$cursor, orderBy:{field:UPDATED_AT, direction:DESC}) {
          pageInfo { hasNextPage endCursor }
          nodes {
            number title body url createdAt updatedAt
            category { name }
            author { login }
            comments(first:100) {
              totalCount
              nodes {
                author { login } body createdAt isAnswer
                replies(first:50) {
                  totalCount
                  nodes { author { login } body createdAt }
                }
              }
            }
          }
        }
      }
    }
    GRAPHQL;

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
     * Every discussion in the repo, newest-updated first, following pagination.
     *
     * @return list<Discussion>
     */
    public function all(string $owner, string $repo): array
    {
        $discussions = [];
        $cursor = null;

        do {
            $page = $this->graphql(['owner' => $owner, 'repo' => $repo, 'cursor' => $cursor]);
            $repository = $page['data']['repository'] ?? null;

            if (! is_array($repository)) {
                throw new RuntimeException(sprintf(
                    'Discussions unavailable for %s/%s (disabled or no access).',
                    $owner,
                    $repo,
                ));
            }

            $connection = $repository['discussions'] ?? [];
            foreach (($connection['nodes'] ?? []) as $node) {
                if (is_array($node)) {
                    $discussions[] = Discussion::fromNode($node);
                }
            }

            $pageInfo = $connection['pageInfo'] ?? [];
            $hasNext = (bool) ($pageInfo['hasNextPage'] ?? false);
            $cursor = $hasNext ? (string) ($pageInfo['endCursor'] ?? '') : null;
        } while ($cursor !== null && $cursor !== '');

        return $discussions;
    }

    /**
     * @param  array<string, mixed>  $variables
     * @return array<string, mixed>
     */
    private function graphql(array $variables): array
    {
        $payload = json_encode(['query' => self::QUERY, 'variables' => $variables], JSON_THROW_ON_ERROR);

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

        return $data;
    }
}
