<?php

declare(strict_types=1);

namespace Bithug\Contracts;

interface TokenProvider
{
    /**
     * A GitHub token ready to drop into an Authorization header or a
     * git-over-HTTPS remote url. Null when no credentials are configured.
     */
    public function token(): ?string;
}
