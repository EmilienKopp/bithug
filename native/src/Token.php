<?php

declare(strict_types=1);

namespace Bithug\Discussions\Native;

/**
 * Native token resolver. The package's GitHubToken leans on Bithug/Config and
 * the PSR stack (which pull in dynamic discovery elephc can't compile), so the
 * binary reads the token directly: env first, then the gh CLI's hosts.yml.
 */
final class Token
{
    public static function resolve(): ?string
    {
        foreach (['GH_TOKEN', 'BITHUG_TOKEN'] as $var) {
            $env = getenv($var);
            if (is_string($env) && $env !== '') {
                return $env;
            }
        }

        $path = self::ghConfigDir().'/hosts.yml';
        if (! is_file($path)) {
            return null;
        }
        $yaml = (string) file_get_contents($path);
        $m = [];
        if (preg_match('/oauth_token:\s*(\S+)/', $yaml, $m) === 1) {
            return $m[1];
        }

        return null;
    }

    private static function ghConfigDir(): string
    {
        $dir = getenv('GH_CONFIG_DIR');
        if (is_string($dir) && $dir !== '') {
            return $dir;
        }
        $xdg = getenv('XDG_CONFIG_HOME');
        $base = is_string($xdg) && $xdg !== '' ? $xdg : (getenv('HOME') ?: '').'/.config';

        return $base.'/gh';
    }
}
