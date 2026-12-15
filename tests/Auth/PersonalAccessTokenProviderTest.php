<?php

declare(strict_types=1);

namespace Bithug\Tests\Auth;

use Bithug\Auth\PersonalAccessTokenProvider;
use PHPUnit\Framework\TestCase;

class PersonalAccessTokenProviderTest extends TestCase
{
    public function test_it_returns_the_token_as_is(): void
    {
        $this->assertSame('ghp_token', (new PersonalAccessTokenProvider('ghp_token'))->token());
    }

    public function test_it_returns_null_for_a_null_token(): void
    {
        $this->assertNull((new PersonalAccessTokenProvider(null))->token());
    }

    public function test_it_returns_null_for_an_empty_token(): void
    {
        $this->assertNull((new PersonalAccessTokenProvider(''))->token());
    }
}
