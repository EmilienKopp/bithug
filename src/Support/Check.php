<?php

declare(strict_types=1);

namespace Bithug\Support;

final class Check
{
    public function __construct(
        public readonly string $name,
        public readonly bool $ok,
        public readonly string $detail = '',
    ) {
    }
}
