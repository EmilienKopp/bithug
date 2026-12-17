<?php

declare(strict_types=1);

namespace Bithug\Discussions\Sync;

/**
 * One pending change to push. `kind` is update-body | update-comment |
 * update-reply | create-comment | create-reply. Updates carry the target node
 * `id`; create-reply carries the parent comment id; create-comment carries
 * neither (the discussion id comes from the {@see Plan}).
 */
final class Action
{
    public function __construct(
        public readonly string $kind,
        public readonly string $body,
        public readonly string $id = '',
        public readonly string $parent = '',
    ) {
    }

    public function isCreate(): bool
    {
        return $this->kind === 'create-comment' || $this->kind === 'create-reply';
    }

    public function label(): string
    {
        return match ($this->kind) {
            'update-body' => 'edit discussion body',
            'update-comment' => 'edit comment '.$this->short($this->id),
            'update-reply' => 'edit reply '.$this->short($this->id),
            'create-comment' => 'new comment',
            'create-reply' => 'reply to '.$this->short($this->parent),
            default => $this->kind,
        };
    }

    private function short(string $id): string
    {
        return strlen($id) > 10 ? substr($id, 0, 10).'…' : $id;
    }
}
