<?php

declare(strict_types=1);

namespace Bithug\Discussions\Sync;

use Bithug\Discussions\GraphQL;

/**
 * The write side of the Discussions GraphQL API: edit a comment or the
 * discussion body, add a comment, reply under a thread, and read a single
 * node's current body for the conflict guard.
 */
class Mutations
{
    public function __construct(private readonly GraphQL $graphql)
    {
    }

    /**
     * Current remote body of a discussion or comment, or null if it is gone.
     */
    public function nodeBody(string $id): ?string
    {
        $query = <<<'Q'
        query($id:ID!) {
          node(id:$id) {
            ... on Discussion { body }
            ... on DiscussionComment { body }
          }
        }
        Q;
        $node = $this->graphql->run($query, ['id' => $id])['node'] ?? null;

        return is_array($node) && isset($node['body']) ? (string) $node['body'] : null;
    }

    public function updateComment(string $id, string $body): string
    {
        $query = <<<'Q'
        mutation($id:ID!, $body:String!) {
          updateDiscussionComment(input:{commentId:$id, body:$body}) { comment { body } }
        }
        Q;
        $data = $this->graphql->run($query, ['id' => $id, 'body' => $body]);

        return (string) ($data['updateDiscussionComment']['comment']['body'] ?? $body);
    }

    public function updateDiscussionBody(string $id, string $body): string
    {
        $query = <<<'Q'
        mutation($id:ID!, $body:String!) {
          updateDiscussion(input:{discussionId:$id, body:$body}) { discussion { body } }
        }
        Q;
        $data = $this->graphql->run($query, ['id' => $id, 'body' => $body]);

        return (string) ($data['updateDiscussion']['discussion']['body'] ?? $body);
    }

    /**
     * Add a comment, or a reply when $replyToId is given.
     *
     * @return array{id: string, body: string}
     */
    public function addComment(string $discussionId, string $body, ?string $replyToId = null): array
    {
        $query = <<<'Q'
        mutation($id:ID!, $body:String!, $replyTo:ID) {
          addDiscussionComment(input:{discussionId:$id, body:$body, replyToId:$replyTo}) {
            comment { id body }
          }
        }
        Q;
        $comment = $this->graphql->run($query, [
            'id' => $discussionId,
            'body' => $body,
            'replyTo' => $replyToId,
        ])['addDiscussionComment']['comment'] ?? [];

        return [
            'id' => (string) ($comment['id'] ?? ''),
            'body' => (string) ($comment['body'] ?? $body),
        ];
    }
}
