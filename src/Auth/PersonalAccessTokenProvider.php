<?php

declare(strict_types=1);

namespace Bithug\Auth;

use Bithug\Contracts\TokenProvider;

/**
 * The simple case: a personal access token handed over as-is. No minting, no
 * expiry, no refresh. Returns null when none is configured so callers can fall
 * back or fail loudly on their own terms.
 */
class PersonalAccessTokenProvider implements TokenProvider
{
    public function __construct(private readonly ?string $token)
    {
    }

    public function token(): ?string
    {
        return ($this->token === null || $this->token === '') ? null : $this->token;
    }
}
