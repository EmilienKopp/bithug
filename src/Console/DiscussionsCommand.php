<?php

declare(strict_types=1);

namespace Bithug\Console;

use Bithug\Discussions\DiscussionsClient;
use Bithug\Discussions\GitHubToken;
use Bithug\Discussions\Mirror;
use Bithug\Discussions\Tui\DiscussionBrowser;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

/**
 * Browse and mirror GitHub Discussions. Discussions are GraphQL-only, so this
 * is the one bithug surface that reaches past REST. Interactive by default;
 * `--mirror` writes every discussion to disk non-interactively.
 */
#[AsCommand(name: 'discussions', description: 'Browse and mirror a repo\'s GitHub Discussions to local markdown.')]
final class DiscussionsCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->addArgument('repos', InputArgument::IS_ARRAY | InputArgument::REQUIRED, 'One or more owner/repo')
            ->addOption('dir', 'd', InputOption::VALUE_REQUIRED, 'Base directory for mirrored markdown', 'docs/discussions')
            ->addOption('mirror', 'm', InputOption::VALUE_NONE, 'Mirror everything to disk without the interactive browser');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        /** @var list<string> $repos */
        $repos = $input->getArgument('repos');
        $dir = (string) $input->getOption('dir');
        $batch = (bool) $input->getOption('mirror');

        $token = GitHubToken::resolve();
        if ($token === null) {
            $io->error('No GitHub token. Configure BITHUG_* auth, or run `gh auth login`.');

            return Command::FAILURE;
        }

        $apiUrl = getenv('BITHUG_API_URL') ?: 'https://api.github.com';
        $client = new DiscussionsClient($token, $apiUrl);

        $byRepo = [];
        foreach ($repos as $repo) {
            [$owner, $name] = array_pad(explode('/', $repo, 2), 2, '');
            if ($owner === '' || $name === '') {
                $io->error(sprintf('"%s" is not a valid owner/repo.', $repo));

                return Command::FAILURE;
            }

            try {
                $byRepo[$repo] = $client->all($owner, $name);
            } catch (Throwable $e) {
                $io->warning($e->getMessage());
                $byRepo[$repo] = [];
            }
        }

        $total = array_sum(array_map('count', $byRepo));
        if ($total === 0) {
            $io->warning('No discussions found.');

            return Command::SUCCESS;
        }

        $interactive = ! $batch
            && DiscussionBrowser::available()
            && function_exists('stream_isatty')
            && @stream_isatty(STDOUT);

        if ($interactive) {
            (new DiscussionBrowser($byRepo, $dir))->run();

            return Command::SUCCESS;
        }

        if (! $batch && ! DiscussionBrowser::available()) {
            $io->note('Install soloterm/screen for the interactive browser; mirroring to disk instead.');
        }

        return $this->mirror($io, $byRepo, $dir);
    }

    /**
     * @param  array<string, list<\Bithug\Discussions\Discussion>>  $byRepo
     */
    private function mirror(SymfonyStyle $io, array $byRepo, string $dir): int
    {
        $mirror = new Mirror();
        $written = 0;

        foreach ($byRepo as $repo => $discussions) {
            $slash = strrpos($repo, '/');
            $repoDir = $slash === false ? $repo : substr($repo, $slash + 1);

            foreach ($discussions as $discussion) {
                $path = $mirror->write($dir, $repoDir, $discussion);
                $written++;

                if ($discussion->hiddenComments() > 0) {
                    $io->warning(sprintf('#%d: %d comments, only %d mirrored (page cap).', $discussion->number, $discussion->commentTotal, $discussion->commentTotal - $discussion->hiddenComments()));
                }
                $output = $io->isVerbose() ? $path : null;
                if ($output !== null) {
                    $io->writeln('  '.$output);
                }
            }
        }

        $io->success(sprintf('Mirrored %d discussion(s) → %s/', $written, rtrim($dir, '/')));

        return Command::SUCCESS;
    }
}
