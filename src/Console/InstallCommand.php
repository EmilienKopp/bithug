<?php

declare(strict_types=1);

namespace Bithug\Console;

use Bithug\Api\AppClient;
use Bithug\Auth\AppJwtFactory;
use Bithug\Config;
use Bithug\Support\EnvFile;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

#[AsCommand(name: 'install', description: "List this app's installations and their ids (no more URL spelunking).")]
final class InstallCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->addOption('write', null, InputOption::VALUE_NONE, 'Write the chosen installation id to the .env file.')
            ->addOption('env', null, InputOption::VALUE_REQUIRED, 'Path to the .env file to write.', '.env');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $config = Config::fromEnv();

        if (empty($config->appId) || empty($config->privateKey)) {
            $io->error('BITHUG_APP_ID and BITHUG_PRIVATE_KEY must be set first.');

            return Command::FAILURE;
        }

        $client = new AppClient(
            new AppJwtFactory($config->appId, $config->privateKey),
            $config->apiUrl,
        );

        try {
            $installations = $client->installations();
        } catch (Throwable $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        if ($installations === []) {
            $io->warning('This app has no installations yet. Install it on an account first.');

            return Command::SUCCESS;
        }

        $rows = array_map(static fn (array $i): array => [
            (string) ($i['id'] ?? ''),
            (string) ($i['account']['login'] ?? '?'),
            (string) ($i['target_type'] ?? '?'),
        ], $installations);

        $io->table(['Installation ID', 'Account', 'Type'], $rows);

        if (! $input->getOption('write')) {
            return Command::SUCCESS;
        }

        $id = count($rows) === 1
            ? $rows[0][0]
            : (string) $io->choice('Which installation?', array_column($rows, 0));

        (new EnvFile((string) $input->getOption('env')))->upsert(['BITHUG_INSTALLATION_ID' => $id]);
        $io->success('Wrote BITHUG_INSTALLATION_ID='.$id.'.');

        return Command::SUCCESS;
    }
}
