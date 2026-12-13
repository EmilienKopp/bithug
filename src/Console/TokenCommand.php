<?php

declare(strict_types=1);

namespace Bithug\Console;

use Bithug\Bithug;
use Bithug\Config;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

#[AsCommand(name: 'token', description: 'Mint and print a token for the configured auth mode.')]
final class TokenCommand extends Command
{
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        try {
            $token = (new Bithug(Config::fromEnv()))->token();
        } catch (Throwable $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        if ($token === null) {
            $io->error('No token available. Check your BITHUG_* configuration.');

            return Command::FAILURE;
        }

        $output->writeln($token);

        return Command::SUCCESS;
    }
}
