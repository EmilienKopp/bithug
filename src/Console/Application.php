<?php

declare(strict_types=1);

namespace Bithug\Console;

use Bithug\Support\EnvFile;
use Symfony\Component\Console\Application as BaseApplication;

/**
 * Builds the standalone `bithug` console, loading ./.env first so BITHUG_*
 * values are visible to the commands without any framework in the picture.
 */
final class Application
{
    public static function create(?string $cwd = null): BaseApplication
    {
        $cwd ??= (string) getcwd();
        self::loadEnv($cwd.'/.env');

        $app = new BaseApplication('bithug', self::version());
        $app->addCommands([
            new CreateAppCommand(),
            new InstallCommand(),
            new TokenCommand(),
            new DoctorCommand(),
            new DiscussionsCommand(),
        ]);

        return $app;
    }

    private static function version(): string
    {
        $file = dirname(__DIR__, 2).'/VERSION';
        $version = is_file($file) ? trim((string) file_get_contents($file)) : '';

        return $version === '' ? 'dev' : $version;
    }

    private static function loadEnv(string $path): void
    {
        foreach ((new EnvFile($path))->read() as $key => $value) {
            if (getenv($key) === false) {
                putenv($key.'='.$value);
            }
        }
    }
}
