<?php

declare(strict_types=1);

namespace Bithug\Console;

use Bithug\Config;
use Bithug\Support\Doctor;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'doctor', description: 'Verify the app id, key, and installation line up and the token exchange works.')]
final class DoctorCommand extends Command
{
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $checks = (new Doctor(Config::fromEnv()))->run();
        $ok = true;

        foreach ($checks as $check) {
            $mark = $check->ok ? '<info>✓</info>' : '<error>✗</error>';
            $io->writeln(sprintf('%s %s — %s', $mark, $check->name, $check->detail));
            $ok = $ok && $check->ok;
        }

        $io->newLine();

        if (! $ok) {
            $io->error('Some checks failed.');

            return Command::FAILURE;
        }

        $io->success('Everything lines up.');

        return Command::SUCCESS;
    }
}
