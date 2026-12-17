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
