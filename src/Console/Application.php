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

        $app = new BaseApplication('bithug', '0.1.0');
        $app->addCommands([
            new CreateAppCommand(),
            new InstallCommand(),
            new TokenCommand(),
            new DoctorCommand(),
        ]);

        return $app;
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
