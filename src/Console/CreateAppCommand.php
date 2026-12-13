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

        $manifest = new Manifest(
            name: trim($name),
            redirectUrl: (string) $input->getOption('redirect'),
            webhookUrl: $input->getOption('webhook-url'),
            public: (bool) $input->getOption('public'),
            permissions: $this->parsePermissions($input->getOption('permission')),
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
            if (! str_contains($permission, ':')) {
                continue;
            }

            [$scope, $level] = explode(':', $permission, 2);
            $parsed[trim($scope)] = trim($level);
        }

        return $parsed;
    }
}
