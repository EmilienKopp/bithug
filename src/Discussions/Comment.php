<?php

declare(strict_types=1);

namespace Bithug\Discussions;

/**
 * A top-level discussion comment, with its threaded replies. `isAnswer` is only
 * ever true in Q&A-category discussions.
 */
final class Comment
{
    /**
     * @param  list<Reply>  $replies
     */
    public function __construct(
        public readonly string $author,
        public readonly string $createdAt,
        public readonly string $body,
        public readonly bool $isAnswer,
        public readonly array $replies,
        public readonly int $replyTotal,
        public readonly string $id = '',
        public readonly bool $viewerDidAuthor = false,
    ) {
    }

    /**
     * @param  array<string, mixed>  $node
     */
    public static function fromNode(array $node): self
    {
        $replies = $node['replies'] ?? [];
        $replyNodes = is_array($replies) ? ($replies['nodes'] ?? []) : [];

        return new self(
            author: self::login($node),
            createdAt: (string) ($node['createdAt'] ?? ''),
            body: (string) ($node['body'] ?? ''),
            isAnswer: (bool) ($node['isAnswer'] ?? false),
            replies: array_map(
                static fn (array $r): Reply => Reply::fromNode($r),
                is_array($replyNodes) ? array_values($replyNodes) : [],
            ),
            replyTotal: is_array($replies) ? (int) ($replies['totalCount'] ?? 0) : 0,
            id: (string) ($node['id'] ?? ''),
            viewerDidAuthor: (bool) ($node['viewerDidAuthor'] ?? false),
        );
    }

    /**
     * Replies dropped by the 50-node reply fetch cap, if any.
     */
    public function hiddenReplies(): int
    {
        return max(0, $this->replyTotal - count($this->replies));
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private static function login(array $node): string
    {
        $author = $node['author'] ?? null;

        return is_array($author) ? (string) ($author['login'] ?? 'unknown') : 'unknown';
    }
}
