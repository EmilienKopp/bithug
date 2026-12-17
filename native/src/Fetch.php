<?php

declare(strict_types=1);

namespace Bithug\Discussions\Native;

use Bithug\Discussions\Discussion;

/**
 * Native GraphQL client. The package's DiscussionsClient uses PSR-18 + php-http
 * discovery (dynamic, non-compilable); the binary talks to GitHub over curl
 * instead, but parses into the same {@see Discussion} the package uses.
 */
final class Fetch
{
    private const QUERY = <<<'Q'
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
                replies(first:50) { totalCount nodes { author { login } body createdAt } }
              }
            }
          }
        }
      }
    }
    Q;

    public function __construct(
        private readonly string $token,
        private readonly string $apiUrl = 'https://api.github.com',
    ) {
    }

    /**
     * @return list<Discussion>
     */
    public function all(string $owner, string $repo): array
    {
        $endpoint = rtrim($this->apiUrl, '/').'/graphql';
        $out = [];
        $cursor = null;

        while (true) {
            $payload = json_encode([
                'query' => self::QUERY,
                'variables' => ['owner' => $owner, 'repo' => $repo, 'cursor' => $cursor],
            ]);
            [$code, $body] = $this->post($endpoint, (string) $payload);
            if ($code < 200 || $code >= 300) {
                fwrite(STDERR, "! $owner/$repo: HTTP $code\n");

                return $out;
            }
            $data = json_decode($body, true);
            if (! is_array($data)) {
                return $out;
            }
            if (isset($data['errors'][0]['message'])) {
                fwrite(STDERR, '! '.$owner.'/'.$repo.': '.$data['errors'][0]['message']."\n");

                return $out;
            }
            $repoNode = $data['data']['repository'] ?? null;
            if (! is_array($repoNode)) {
                fwrite(STDERR, "! $owner/$repo: discussions unavailable (disabled or no access)\n");

                return $out;
            }
            $conn = $repoNode['discussions'] ?? [];
            foreach (($conn['nodes'] ?? []) as $node) {
                if (is_array($node)) {
                    $out[] = Discussion::fromNode($node);
                }
            }
            $page = $conn['pageInfo'] ?? [];
            if (! ($page['hasNextPage'] ?? false)) {
                break;
            }
            $cursor = (string) ($page['endCursor'] ?? '');
            if ($cursor === '') {
                break;
            }
        }

        return $out;
    }

    /**
     * @return array{int, string} [status, body]
     */
    private function post(string $url, string $body): array
    {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer '.$this->token,
            'User-Agent: bithug',
            'Content-Type: application/json',
            'Accept: application/vnd.github+json',
        ]);
        $res = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

        return [$code, is_string($res) ? $res : ''];
    }
}
