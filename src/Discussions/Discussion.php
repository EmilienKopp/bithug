<?php

declare(strict_types=1);

namespace Bithug\Discussions;

/**
 * A single GitHub Discussion with its comment thread, as returned by the
 * GraphQL API. Discussions are GraphQL-only; the REST API does not expose them.
 */
final class Discussion
{
    /**
     * @param  list<Comment>  $comments
     */
    public function __construct(
        public readonly int $number,
        public readonly string $title,
        public readonly string $body,
        public readonly string $url,
        public readonly string $author,
        public readonly string $category,
        public readonly string $createdAt,
        public readonly string $updatedAt,
        public readonly array $comments,
        public readonly int $commentTotal,
        public readonly string $id = '',
        public readonly bool $viewerDidAuthor = false,
    ) {
    }

    /**
     * @param  array<string, mixed>  $node
     */
    public static function fromNode(array $node): self
    {
        $comments = $node['comments'] ?? [];
        $commentNodes = is_array($comments) ? ($comments['nodes'] ?? []) : [];
        $author = $node['author'] ?? null;
        $category = $node['category'] ?? null;

        return new self(
            number: (int) ($node['number'] ?? 0),
            title: (string) ($node['title'] ?? ''),
            body: (string) ($node['body'] ?? ''),
            url: (string) ($node['url'] ?? ''),
            author: is_array($author) ? (string) ($author['login'] ?? 'unknown') : 'unknown',
            category: is_array($category) ? (string) ($category['name'] ?? '') : '',
            createdAt: (string) ($node['createdAt'] ?? ''),
            updatedAt: (string) ($node['updatedAt'] ?? ''),
            comments: array_map(
                static fn (array $c): Comment => Comment::fromNode($c),
                is_array($commentNodes) ? array_values($commentNodes) : [],
            ),
            commentTotal: is_array($comments) ? (int) ($comments['totalCount'] ?? 0) : 0,
            id: (string) ($node['id'] ?? ''),
            viewerDidAuthor: (bool) ($node['viewerDidAuthor'] ?? false),
        );
    }

    /**
     * Comments dropped by the 100-node comment fetch cap, if any.
     */
    public function hiddenComments(): int
    {
        return max(0, $this->commentTotal - count($this->comments));
    }

    /**
     * A filesystem-safe `<number>-<slug>.md` name derived from the title.
     */
    public function filename(): string
    {
        $slug = strtolower($this->title);
        $slug = (string) preg_replace('/[^a-z0-9]+/', '-', $slug);
        $slug = trim($slug, '-');
        if (strlen($slug) > 60) {
            $slug = rtrim(substr($slug, 0, 60), '-');
        }
        $slug = $slug === '' ? 'discussion' : $slug;

        return $this->number.'-'.$slug.'.md';
    }
}
