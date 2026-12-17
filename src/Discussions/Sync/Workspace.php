<?php

declare(strict_types=1);

namespace Bithug\Discussions\Sync;

use Bithug\Discussions\Discussion;
use Bithug\Discussions\DiscussionsClient;
use Bithug\Discussions\GraphQL;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The local mirror of discussions and the operations over it: pull (write
 * files), status (local pending changes), and push (sync edits back, guarding
 * conflicts). Command and TUI both drive this, so the flow lives in one place.
 */
final class Workspace
{
    private DiscussionsClient $client;

    private Syncer $syncer;

    private DocFormat $format;

    private Planner $planner;

    public function __construct(
        private readonly string $dir,
        string $token,
        string $apiUrl = 'https://api.github.com',
    ) {
        $graphql = new GraphQL($token, $apiUrl);
        $this->client = new DiscussionsClient($token, $apiUrl);
        $this->syncer = new Syncer(new Mutations($graphql));
        $this->format = new DocFormat();
        $this->planner = new Planner();
    }

    /**
     * @param  list<string>  $repos  owner/repo
     * @return int  discussions written
     */
    public function pull(array $repos): int
    {
        $count = 0;
        foreach ($repos as $repo) {
            $slash = strpos($repo, '/');
            if ($slash === false) {
                continue;
            }
            foreach ($this->client->all(substr($repo, 0, $slash), substr($repo, $slash + 1)) as $d) {
                $this->write($repo, $d);
                $count++;
            }
        }

        return $count;
    }

    /**
     * Discussion files in the workspace (those with a sync sidecar).
     *
     * @return list<string>
     */
    public function files(): array
    {
        if (! is_dir($this->dir)) {
            return [];
        }
        $out = [];
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->dir, RecursiveDirectoryIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $path = (string) $file;
            if (str_ends_with($path, '.md') && is_file(SyncState::sidecarPath($path))) {
                $out[] = $path;
            }
        }
        sort($out);

        return $out;
    }

    public function planFor(string $file): Plan
    {
        $state = SyncState::read($file);
        if ($state === null) {
            return new Plan('', '', 0, []);
        }
        $regions = $this->format->parse((string) file_get_contents($file))['regions'];

        return $this->planner->plan($regions, $state);
    }

    /**
     * Push one file's pending changes. On a clean push that changed anything,
     * re-pull the discussion so created comments gain editable anchors.
     */
    public function push(string $file, bool $dryRun = false): PushResult
    {
        $state = SyncState::read($file);
        if ($state === null) {
            return new PushResult();
        }
        $plan = $this->planFor($file);
        if ($plan->isEmpty()) {
            return new PushResult();
        }

        $result = $this->syncer->push($plan, $state, $dryRun);
        if ($dryRun) {
            return $result;
        }

        if ($result->clean() && $result->touched()) {
            $this->repull($file, $state);
        } else {
            $state->write($file); // persist advanced baselines; keep file for conflict resolution
        }

        return $result;
    }

    private function repull(string $file, SyncState $state): void
    {
        $slash = strpos($state->repo, '/');
        if ($slash === false) {
            return;
        }
        $fresh = $this->client->one(substr($state->repo, 0, $slash), substr($state->repo, $slash + 1), $state->number);
        if ($fresh !== null) {
            $this->persist($file, $fresh, $state->repo);
        }
    }

    private function write(string $repo, Discussion $d): string
    {
        $slash = strrpos($repo, '/');
        $repoDir = $slash === false ? $repo : substr($repo, $slash + 1);
        $path = rtrim($this->dir, '/').'/'.$repoDir.'/'.$d->filename();
        $dir = dirname($path);
        if (! is_dir($dir)) {
            mkdir($dir, 0o755, true);
        }
        $this->persist($path, $d, $repo);

        return $path;
    }

    private function persist(string $path, Discussion $d, string $repo): void
    {
        file_put_contents($path, $this->format->render($d, $repo));
        SyncState::fromDiscussion($d, $repo)->write($path);
    }
}
