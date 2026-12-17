<?php

declare(strict_types=1);

namespace Bithug\Discussions\Sync;

/**
 * Outcome of pushing one discussion's plan: what was (or would be) applied,
 * what was created, what hit a remote conflict, and any errors.
 */
final class PushResult
{
    /**
     * @param  list<string>  $applied
     * @param  list<string>  $created
     * @param  list<string>  $conflicts
     * @param  list<string>  $errors
     */
    public function __construct(
        public array $applied = [],
        public array $created = [],
        public array $conflicts = [],
        public array $errors = [],
    ) {
    }

    public function hasConflicts(): bool
    {
        return $this->conflicts !== [];
    }

    public function clean(): bool
    {
        return $this->conflicts === [] && $this->errors === [];
    }

    public function touched(): bool
    {
        return $this->applied !== [] || $this->created !== [];
    }
}
