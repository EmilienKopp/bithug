<?php

declare(strict_types=1);

namespace Bithug\Console;

use Bithug\Config;
use Bithug\Manifest\LocalManifestFlow;
use Bithug\Manifest\Manifest;
use Bithug\Manifest\ManifestConverter;
use Bithug\Support\EnvFile;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

#[AsCommand(name: 'create-app', description: 'Create a GitHub App via the manifest flow and write its credentials to .env.')]
final class CreateAppCommand extends Command
{
    /**
     * Common scopes offered interactively, each defaulting to read-only.
     * Tweak the level afterwards in the app's settings.
     */
    private const COMMON_PERMISSIONS = [
        'metadata',
        'contents',
        'pull_requests',
        'issues',
        'checks',
        'actions',
        'deployments',
        'members',
    ];

    protected function configure(): void
    {
        $this
            ->addOption('name', null, InputOption::VALUE_REQUIRED, 'The GitHub App name.')
            ->addOption('redirect', null, InputOption::VALUE_REQUIRED, 'Local redirect url to listen on.', 'http://127.0.0.1:8099/callback')
            ->addOption('org', null, InputOption::VALUE_REQUIRED, 'Create the app under this organization instead of your account.')
            ->addOption('webhook-url', null, InputOption::VALUE_REQUIRED, 'Webhook delivery url.')
            ->addOption('permission', 'p', InputOption::VALUE_IS_ARRAY | InputOption::VALUE_REQUIRED, 'Permission as scope:level, e.g. contents:write.')
            ->addOption('event', 'e', InputOption::VALUE_IS_ARRAY | InputOption::VALUE_REQUIRED, 'Webhook event to subscribe to, e.g. push.')
            ->addOption('public', null, InputOption::VALUE_NONE, 'Make the app public.')
            ->addOption('env', null, InputOption::VALUE_REQUIRED, 'Path to the .env file to write.', '.env');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $name = $input->getOption('name') ?? $io->ask('GitHub App name');

        if (! is_string($name) || trim($name) === '') {
            $io->error('A name is required.');

            return Command::FAILURE;
        }

        $permissions = $this->parsePermissions($input->getOption('permission'));

        if ($permissions === [] && $input->isInteractive()) {
            $permissions = $this->askPermissions($io);
        }

        if ($permissions === []) {
            $io->warning('No permissions requested. GitHub 404s the install for an app that asks for nothing, so you will not be able to install this one until you add a permission in its settings.');
        }

        $manifest = new Manifest(
            name: trim($name),
            redirectUrl: (string) $input->getOption('redirect'),
            webhookUrl: $input->getOption('webhook-url'),
            public: (bool) $input->getOption('public'),
            permissions: $permissions,
            events: array_values($input->getOption('event')),
        );

        $config = Config::fromEnv();
        $flow = new LocalManifestFlow(new ManifestConverter($config->apiUrl));

        $io->note('A browser window needs to open GitHub to confirm the app. Keep this terminal running.');

        try {
            $credentials = $flow->run(
                manifest: $manifest,
                org: $input->getOption('org'),
                announce: fn (string $url) => $io->writeln("Open <href={$url}>{$url}</> to create the app."),
            );
        } catch (Throwable $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        (new EnvFile((string) $input->getOption('env')))->upsert($credentials->toEnv());

        $io->success(sprintf(
            'Created "%s" (id %d). Credentials written to %s.',
            $credentials->name,
            $credentials->id,
            (string) $input->getOption('env'),
        ));

        if ($credentials->htmlUrl !== null) {
            $io->writeln('Install it: '.$credentials->htmlUrl.'/installations/new');
        }

        return Command::SUCCESS;
    }

    /**
     * @param  list<string>  $permissions
     * @return array<string, string>
     */
    private function parsePermissions(array $permissions): array
    {
        $parsed = [];

        foreach ($permissions as $permission) {
            [$scope, $level] = str_contains($permission, ':')
                ? explode(':', $permission, 2)
                : [$permission, 'read'];

            if (trim($scope) === '') {
                continue;
            }

            $parsed[trim($scope)] = trim($level);
        }

        return $parsed;
    }

    /**
     * Interactive fallback when no --permission was given: pick from common
     * scopes, each granted read-only. Returns [] if the user picks nothing.
     *
     * @return array<string, string>
     */
    private function askPermissions(SymfonyStyle $io): array
    {
        $io->note('A GitHub App needs at least one permission to be installable. Pick the scopes it needs (granted read-only; raise them later in the app settings).');

        $chosen = $io->choice(
            'Permissions to request',
            self::COMMON_PERMISSIONS,
            'metadata',
            true,
        );

        $parsed = [];

        foreach ($chosen as $scope) {
            $parsed[$scope] = 'read';
        }

        return $parsed;
    }
}
