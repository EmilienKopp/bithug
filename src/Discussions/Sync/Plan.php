<?php

declare(strict_types=1);

namespace Bithug\Discussions\Sync;

/**
 * The pending changes for one discussion file: its discussion id (for creates)
 * plus the ordered list of {@see Action}s.
 */
final class Plan
{
    /**
     * @param  list<Action>  $actions
     */
    public function __construct(
        public readonly string $discussion,
        public readonly string $repo,
        public readonly int $number,
        public readonly array $actions,
    ) {
    }

    public function isEmpty(): bool
    {
        return $this->actions === [];
    }

    public function count(): int
    {
        return count($this->actions);
    }
}
