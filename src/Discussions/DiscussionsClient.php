<?php

declare(strict_types=1);

namespace Bithug\Discussions;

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
    private const FIELDS = <<<'GRAPHQL'
    id number title body url createdAt updatedAt viewerDidAuthor
    category { name }
    author { login }
    comments(first:100) {
      totalCount
      nodes {
        id author { login } body createdAt isAnswer viewerDidAuthor
        replies(first:50) {
          totalCount
          nodes { id author { login } body createdAt viewerDidAuthor }
        }
      }
    }
    GRAPHQL;

    private GraphQL $graphql;

    public function __construct(
        string $token,
        string $apiUrl = 'https://api.github.com',
        ?ClientInterface $http = null,
        ?RequestFactoryInterface $requestFactory = null,
        ?StreamFactoryInterface $streamFactory = null,
    ) {
        $this->graphql = new GraphQL($token, $apiUrl, $http, $requestFactory, $streamFactory);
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

        $query = 'query($owner:String!, $repo:String!, $cursor:String) {
          repository(owner:$owner, name:$repo) {
            discussions(first:30, after:$cursor, orderBy:{field:UPDATED_AT, direction:DESC}) {
              pageInfo { hasNextPage endCursor }
              nodes { '.self::FIELDS.' }
            }
          }
        }';

        do {
            $data = $this->graphql->run($query, ['owner' => $owner, 'repo' => $repo, 'cursor' => $cursor]);
            $repository = $data['repository'] ?? null;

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
     * A single discussion by number, or null if it does not exist. Used to
     * re-pull after a push so new comments gain their editable anchors.
     */
    public function one(string $owner, string $repo, int $number): ?Discussion
    {
        $query = 'query($owner:String!, $repo:String!, $number:Int!) {
          repository(owner:$owner, name:$repo) {
            discussion(number:$number) { '.self::FIELDS.' }
          }
        }';

        $data = $this->graphql->run($query, ['owner' => $owner, 'repo' => $repo, 'number' => $number]);
        $node = $data['repository']['discussion'] ?? null;

        return is_array($node) ? Discussion::fromNode($node) : null;
    }
}
