<?php

declare(strict_types=1);

namespace Bithug\Discussions;

/**
 * A reply to a discussion comment. Threaded one level under a {@see Comment}.
 */
final class Reply
{
    public function __construct(
        public readonly string $author,
        public readonly string $createdAt,
        public readonly string $body,
        public readonly string $id = '',
        public readonly bool $viewerDidAuthor = false,
    ) {
    }

    /**
     * @param  array<string, mixed>  $node
     */
    public static function fromNode(array $node): self
    {
        return new self(
            author: self::login($node),
            createdAt: (string) ($node['createdAt'] ?? ''),
            body: (string) ($node['body'] ?? ''),
            id: (string) ($node['id'] ?? ''),
            viewerDidAuthor: (bool) ($node['viewerDidAuthor'] ?? false),
        );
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
