<?php

declare(strict_types=1);

namespace Bithug\Tests;

use Bithug\Auth\InstallationTokenProvider;
use Bithug\Auth\PersonalAccessTokenProvider;
use Bithug\Bithug;
use Bithug\Exceptions\MissingCredentialsException;
use PHPUnit\Framework\TestCase;

class BithugTest extends TestCase
{
    public function test_pat_mode_resolves_the_pat_provider_and_returns_the_token(): void
    {
        $bithug = Bithug::fromArray([
            'auth' => 'pat',
            'pat' => 'ghp_token',
        ]);

        $this->assertInstanceOf(PersonalAccessTokenProvider::class, $bithug->provider());
        $this->assertSame('ghp_token', $bithug->token());
    }

    public function test_installation_mode_resolves_the_installation_provider(): void
    {
        $bithug = Bithug::fromArray([
            'auth' => 'installation',
            'app' => ['id' => '1', 'private_key' => 'key', 'installation_id' => 42],
        ]);

        $this->assertInstanceOf(InstallationTokenProvider::class, $bithug->provider());
    }

    public function test_the_resolved_provider_is_memoized(): void
    {
        $bithug = Bithug::fromArray(['auth' => 'pat', 'pat' => 'x']);

        $this->assertSame($bithug->provider(), $bithug->provider());
    }

    public function test_unknown_auth_mode_throws(): void
    {
        $this->expectException(MissingCredentialsException::class);

        Bithug::fromArray(['auth' => 'nonsense'])->provider();
    }
}
