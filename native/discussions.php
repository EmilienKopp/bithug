<?php

declare(strict_types=1);

/**
 * bithug-discussions — standalone binary entry point, compiled with elephc.
 *
 * elephc compiles a static subset of PHP: it follows `require` with
 * compile-time-constant paths and resolves namespaced classes, but it cannot
 * run Composer's autoloader (its ClassLoader does `include $file` on a runtime
 * variable). So this bootstrap requires each class explicitly instead of
 * `vendor/autoload.php`. The pure domain classes are the *real* package
 * sources, reused verbatim; only the GitHub transport (curl), token lookup, and
 * TUI compositor are native-specific, because the package's PSR-18/soloterm
 * versions don't pass elephc's checker.
 *
 * Build (from this directory):
 *   elephc native add curl && elephc native add pcre2   # one-time
 *   elephc build --target linux-x86_64 discussions.php -o bithug-discussions
 */

// Reused package domain classes (pure, compile unchanged).
require __DIR__.'/../src/Discussions/Reply.php';
require __DIR__.'/../src/Discussions/Comment.php';
require __DIR__.'/../src/Discussions/Discussion.php';
require __DIR__.'/../src/Discussions/MarkdownRenderer.php';
require __DIR__.'/../src/Discussions/Mirror.php';

// Native adapters (curl transport, token lookup, stty/TextScreen TUI).
require __DIR__.'/src/Token.php';
require __DIR__.'/src/Fetch.php';
require __DIR__.'/src/TextScreen.php';
require __DIR__.'/src/Browser.php';

use Bithug\Discussions\Discussion;
use Bithug\Discussions\Mirror;
use Bithug\Discussions\Native\Browser;
use Bithug\Discussions\Native\Fetch;
use Bithug\Discussions\Native\Token;

/**
 * @param  list<string>  $argv
 */
function run(array $argv): int
{
    $repos = [];
    $dir = 'docs/discussions';
    $batch = false;
    $n = count($argv);
    for ($i = 1; $i < $n; $i++) {
        $arg = $argv[$i];
        if ($arg === '--mirror' || $arg === '-m') {
            $batch = true;
        } elseif ($arg === '--dir' || $arg === '-d') {
            $dir = $argv[++$i] ?? $dir;
        } elseif ($arg !== '' && $arg[0] !== '-') {
            $repos[] = $arg;
        }
    }

    if ($repos === []) {
        fwrite(STDERR, "usage: bithug-discussions <owner/repo>... [--mirror] [--dir DIR]\n");

        return 2;
    }

    $token = Token::resolve();
    if ($token === null) {
        fwrite(STDERR, "No token. Set GH_TOKEN or BITHUG_TOKEN, or run `gh auth login`.\n");

        return 1;
    }

    $apiUrl = getenv('BITHUG_API_URL') ?: 'https://api.github.com';
    $fetch = new Fetch($token, $apiUrl);

    $byRepo = [];
    foreach ($repos as $repo) {
        $slash = strpos($repo, '/');
        if ($slash === false) {
            fwrite(STDERR, '"'.$repo."\" is not owner/repo\n");

            return 1;
        }
        $byRepo[$repo] = $fetch->all(substr($repo, 0, $slash), substr($repo, $slash + 1));
    }

    $total = 0;
    foreach ($byRepo as $list) {
        $total += count($list);
    }
    if ($total === 0) {
        fwrite(STDERR, "No discussions found.\n");

        return 0;
    }

    $interactive = ! $batch && function_exists('stream_isatty') && @stream_isatty(STDOUT) && @stream_isatty(STDIN);
    if ($interactive) {
        return (new Browser($byRepo, $dir))->run();
    }

    $mirror = new Mirror();
    $written = 0;
    foreach ($byRepo as $repo => $list) {
        $slash = strrpos($repo, '/');
        $repoDir = $slash === false ? $repo : substr($repo, $slash + 1);
        /** @var Discussion $d */
        foreach ($list as $d) {
            $mirror->write($dir, $repoDir, $d);
            $written++;
        }
    }
    fwrite(STDOUT, 'Mirrored '.$written.' discussion(s) -> '.rtrim($dir, '/')."/\n");

    return 0;
}

exit(run($argv));
