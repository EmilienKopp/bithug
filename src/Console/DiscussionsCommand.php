<?php

declare(strict_types=1);

namespace Bithug\Console;

use Bithug\Discussions\GitHubToken;
use Bithug\Discussions\Sync\Plan;
use Bithug\Discussions\Sync\PushResult;
use Bithug\Discussions\Sync\Tui;
use Bithug\Discussions\Sync\Workspace;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

/**
 * Pull GitHub Discussions to local markdown, then edit your own comments in
 * your editor and push them back: a git-style pull/push for discussions.
 *
 *   bithug discussions pull  <owner/repo>...   mirror discussions to --dir
 *   bithug discussions status                  show local edits pending push
 *   bithug discussions push  [--dry-run]       push your edits (sync is an alias)
 */
#[AsCommand(name: 'discussions', description: 'Pull/push your GitHub Discussions comments as local markdown.')]
final class DiscussionsCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->addArgument('action', InputArgument::OPTIONAL, 'pull | status | push (sync); omit for the interactive dashboard', '')
            ->addArgument('repos', InputArgument::IS_ARRAY, 'owner/repo (for pull)')
            ->addOption('dir', 'd', InputOption::VALUE_REQUIRED, 'Workspace directory', 'docs/discussions')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Push: show what would change, write nothing')
            ->addOption('yes', 'y', InputOption::VALUE_NONE, 'Push: do not ask for confirmation');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $action = (string) $input->getArgument('action');
        $dir = (string) $input->getOption('dir');

        $token = GitHubToken::resolve();
        if ($token === null) {
            $io->error('No GitHub token. Configure BITHUG_* auth, or run `gh auth login`.');

            return Command::FAILURE;
        }
        $workspace = new Workspace($dir, $token, getenv('BITHUG_API_URL') ?: 'https://api.github.com');

        return match ($action) {
            '' => (new Tui($workspace, $dir))->run(),
            'pull' => $this->pull($io, $workspace, $input, $dir),
            'status' => $this->status($io, $workspace, $dir),
            'push', 'sync' => $this->push($io, $workspace, $input, $dir),
            default => $this->unknown($io, $action),
        };
    }

    private function pull(SymfonyStyle $io, Workspace $workspace, InputInterface $input, string $dir): int
    {
        /** @var list<string> $repos */
        $repos = $input->getArgument('repos');
        if ($repos === []) {
            $io->error('pull needs at least one owner/repo.');

            return Command::FAILURE;
        }

        try {
            $count = $workspace->pull($repos);
        } catch (Throwable $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        $io->success(sprintf('Pulled %d discussion(s) into %s/', $count, rtrim($dir, '/')));
        $io->text('Edit your own comments in the files, then: bithug discussions push');

        return Command::SUCCESS;
    }

    private function status(SymfonyStyle $io, Workspace $workspace, string $dir): int
    {
        $pending = 0;
        foreach ($workspace->files() as $file) {
            $plan = $workspace->planFor($file);
            if ($plan->isEmpty()) {
                continue;
            }
            $pending += $plan->count();
            $io->section($this->rel($file, $dir));
            $io->listing(array_map(static fn ($a) => $a->label(), $plan->actions));
        }

        $pending === 0
            ? $io->success('Nothing to push. Everything matches GitHub.')
            : $io->note($pending.' change(s) pending. Push with: bithug discussions push');

        return Command::SUCCESS;
    }

    private function push(SymfonyStyle $io, Workspace $workspace, InputInterface $input, string $dir): int
    {
        $dryRun = (bool) $input->getOption('dry-run');

        $plans = [];
        foreach ($workspace->files() as $file) {
            $plan = $workspace->planFor($file);
            if (! $plan->isEmpty()) {
                $plans[$file] = $plan;
            }
        }
        if ($plans === []) {
            $io->success('Nothing to push.');

            return Command::SUCCESS;
        }

        foreach ($plans as $file => $plan) {
            /** @var Plan $plan */
            $io->section($this->rel($file, $dir));
            $io->listing(array_map(static fn ($a) => $a->label(), $plan->actions));
        }

        if ($dryRun) {
            $io->note('Dry run: nothing was pushed. Conflicts are still checked below.');
        } elseif (! $input->getOption('yes') && ! $io->confirm('Push these changes to GitHub?', false)) {
            $io->warning('Aborted.');

            return Command::SUCCESS;
        }

        $conflicts = 0;
        $errors = 0;
        foreach (array_keys($plans) as $file) {
            $result = $workspace->push($file, $dryRun);
            $this->report($io, $this->rel($file, $dir), $result);
            $conflicts += count($result->conflicts);
            $errors += count($result->errors);
        }

        if ($conflicts > 0) {
            $io->warning($conflicts.' change(s) conflicted (remote moved since pull). Re-pull those discussions and reapply.');
        }

        return $errors > 0 ? Command::FAILURE : Command::SUCCESS;
    }

    private function report(SymfonyStyle $io, string $label, PushResult $result): void
    {
        foreach ($result->applied as $a) {
            $io->writeln('  <info>✓</info> '.$a);
        }
        foreach ($result->created as $c) {
            $io->writeln('  <info>+</info> '.$c);
        }
        foreach ($result->conflicts as $c) {
            $io->writeln('  <comment>! conflict</comment> '.$c);
        }
        foreach ($result->errors as $e) {
            $io->writeln('  <error>✗</error> '.$e);
        }
    }

    private function unknown(SymfonyStyle $io, string $action): int
    {
        $io->error(sprintf('Unknown action "%s". Use pull, status, or push.', $action));

        return Command::FAILURE;
    }

    private function rel(string $file, string $dir): string
    {
        $prefix = rtrim($dir, '/').'/';

        return str_starts_with($file, $prefix) ? substr($file, strlen($prefix)) : $file;
    }
}
