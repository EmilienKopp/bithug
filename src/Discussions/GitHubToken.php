<?php

declare(strict_types=1);

namespace Bithug\Discussions;

use Bithug\Bithug;
use Bithug\Config;
use Throwable;

/**
 * Resolves a GitHub token for the Discussions API: bithug's own token() handle
 * when BITHUG_* is configured, else the `gh` CLI. The gh path tries
 * `gh auth token` (modern gh) and falls back to reading `hosts.yml`, since
 * older gh releases lack that subcommand.
 */
final class GitHubToken
{
    /**
     * A GitHub token is a single whitespace-free string. Used to reject stray
     * CLI output (e.g. an old gh printing usage text instead of a token).
     */
    private const TOKEN = '/^(gh[a-z]_[A-Za-z0-9]{20,}|github_pat_[A-Za-z0-9_]{20,}|[A-Za-z0-9_]{30,255})$/';

    /**
     * @param  callable(string): (string|false|null)  $shell  seam for testing
     * @param  callable(string): (string|false)  $read   seam for testing
     */
    public static function resolve(?callable $shell = null, ?callable $read = null): ?string
    {
        try {
            $token = (new Bithug(Config::fromEnv()))->token();
            if (is_string($token) && $token !== '') {
                return $token;
            }
        } catch (Throwable) {
            // Not configured for bithug auth; fall through to the gh CLI.
        }

        $shell ??= static fn (string $cmd): string|false|null => shell_exec($cmd);

        return self::fromGhCli($shell) ?? self::fromGhConfig($read);
    }

    /**
     * @param  callable(string): (string|false|null)  $shell
     */
    private static function fromGhCli(callable $shell): ?string
    {
        return self::pick($shell('gh auth token 2>/dev/null'));
    }

    /**
     * @param  (callable(string): (string|false))|null  $read
     */
    private static function fromGhConfig(?callable $read): ?string
    {
        $read ??= static fn (string $path): string|false => is_file($path) ? @file_get_contents($path) : false;

        $dir = getenv('GH_CONFIG_DIR')
            ?: (getenv('XDG_CONFIG_HOME') ?: (getenv('HOME').'/.config')).'/gh';
        $contents = $read($dir.'/hosts.yml');
        if (! is_string($contents) || $contents === '') {
            return null;
        }

        if (preg_match('/oauth_token:\s*(\S+)/', $contents, $m) === 1) {
            return self::pick($m[1]);
        }

        return null;
    }

    /**
     * First whitespace-free, token-shaped line, or null.
     */
    private static function pick(string|false|null $raw): ?string
    {
        if (! is_string($raw)) {
            return null;
        }

        foreach (preg_split('/\R/', $raw) ?: [] as $line) {
            $line = trim($line);
            if (preg_match(self::TOKEN, $line) === 1) {
                return $line;
            }
        }

        return null;
    }
}
