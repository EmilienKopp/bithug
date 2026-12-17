<?php

declare(strict_types=1);

namespace Bithug\Discussions\Sync;

/**
 * One editable span parsed out of a local discussion file, delimited by
 * `<!--bithug:...-->` anchors. Only your own content and the create-slots are
 * anchored; everyone else's comments are plain context the parser ignores.
 *
 * Types:
 *   body         — the discussion body (you authored it);        id = discussion id
 *   comment      — one of your top-level comments;               id = comment id
 *   reply        — one of your replies;                          id = reply id
 *   reply-to     — a create-slot to reply under a thread;        parent = top comment id
 *   new-comment  — a create-slot for a new top-level comment
 */
final class Region
{
    public function __construct(
        public readonly string $type,
        public readonly string $id,
        public readonly string $parent,
        public readonly string $body,
    ) {
    }

    public function isEmpty(): bool
    {
        return trim($this->body) === '';
    }
}
