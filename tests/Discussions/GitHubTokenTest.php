<?php

declare(strict_types=1);

namespace Bithug\Tests\Discussions;

use Bithug\Discussions\GitHubToken;
use PHPUnit\Framework\TestCase;

final class GitHubTokenTest extends TestCase
{
    public function test_it_uses_a_valid_gh_cli_token(): void
    {
        $token = GitHubToken::resolve(
            shell: static fn (): string => "ghp_abcdefghijklmnopqrstuvwxyz0123456789\n",
            read: static fn (): string|false => false,
        );

        $this->assertSame('ghp_abcdefghijklmnopqrstuvwxyz0123456789', $token);
    }

    public function test_it_rejects_cli_usage_text_and_falls_back_to_hosts_yml(): void
    {
        $usage = "unknown command \"token\" for \"gh auth\"\n\nUsage:  gh auth <command>\n  login\n  logout\n";

        $token = GitHubToken::resolve(
            shell: static fn (): string => $usage,
            read: static fn (): string => "github.com:\n    oauth_token: gho_zyxwvutsrqponmlkjihgfedcba9876543210\n",
        );

        $this->assertSame('gho_zyxwvutsrqponmlkjihgfedcba9876543210', $token);
    }

    public function test_it_returns_null_when_nothing_is_available(): void
    {
        $token = GitHubToken::resolve(
            shell: static fn (): string => "unknown command\nUsage: gh\n",
            read: static fn (): string|false => false,
        );

        $this->assertNull($token);
    }
}
