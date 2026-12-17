<?php

declare(strict_types=1);

namespace Bithug\Discussions\Sync;

use function Laravel\Prompts\clear;
use function Laravel\Prompts\confirm;
use function Laravel\Prompts\info;
use function Laravel\Prompts\intro;
use function Laravel\Prompts\note;
use function Laravel\Prompts\outro;
use function Laravel\Prompts\select;
use function Laravel\Prompts\spin;
use function Laravel\Prompts\table;
use function Laravel\Prompts\text;
use function Laravel\Prompts\warning;

/**
 * The sync dashboard: a Laravel Prompts loop over the {@see Workspace}. It shows
 * each discussion's status (synced / N pending), and drives pull, push, and
 * opening a file in your editor. It is a control surface, not a document
 * viewer: reading and editing happen in your own editor.
 */
final class Tui
{
    public function __construct(
        private readonly Workspace $workspace,
        private readonly string $dir,
    ) {
    }

    public function run(): int
    {
        intro('bithug · discussions sync');

        while (true) {
            clear();
            $files = $this->workspace->files();
            $this->showStatus($files);

            $choice = select('Action', $this->menu($files), scroll: 10);
            if ($choice === 'quit') {
                outro('Done.');

                return 0;
            }
            match ($choice) {
                'sync' => $this->sync($files),
                'edit' => $this->edit($files),
                'pull' => $this->pull(),
                default => null, // refresh
            };
        }
    }

    /**
     * @param  list<string>  $files
     */
    private function showStatus(array $files): void
    {
        if ($files === []) {
            note('No discussions pulled yet. Choose "Pull a repo".');

            return;
        }
        $rows = [];
        foreach ($files as $file) {
            $plan = $this->workspace->planFor($file);
            $rows[] = [$this->rel($file), $plan->isEmpty() ? '✓ synced' : $plan->count().' pending'];
        }
        table(['Discussion', 'Status'], $rows);
    }

    /**
     * @param  list<string>  $files
     * @return array<string, string>
     */
    private function menu(array $files): array
    {
        $menu = [];
        if ($this->pending($files) !== []) {
            $menu['sync'] = 'Sync pending changes to GitHub';
        }
        if ($files !== []) {
            $menu['edit'] = 'Open a discussion in $EDITOR';
        }
        $menu['pull'] = 'Pull a repo';
        $menu['refresh'] = 'Refresh';
        $menu['quit'] = 'Quit';

        return $menu;
    }

    /**
     * @param  list<string>  $files
     */
    private function sync(array $files): void
    {
        $pending = $this->pending($files);
        if ($pending === []) {
            note('Nothing to push.');

            return;
        }

        foreach ($pending as $file) {
            $plan = $this->workspace->planFor($file);
            note($this->rel($file)."\n  - ".implode("\n  - ", array_map(static fn ($a) => $a->label(), $plan->actions)));
        }
        if (! confirm('Push these changes to GitHub?', default: false)) {
            return;
        }

        foreach ($pending as $file) {
            /** @var PushResult $result */
            $result = spin(fn (): PushResult => $this->workspace->push($file, false), 'Pushing '.$this->rel($file));
            $this->report($file, $result);
        }
    }

    /**
     * @param  list<string>  $files
     */
    private function edit(array $files): void
    {
        if ($files === []) {
            return;
        }
        $options = [];
        foreach ($files as $file) {
            $options[$file] = $this->rel($file);
        }
        $file = (string) select('Open which?', $options, scroll: 10);
        $editor = getenv('EDITOR') ?: (getenv('VISUAL') ?: 'vi');
        passthru($editor.' '.escapeshellarg($file));
    }

    private function pull(): void
    {
        $repo = trim((string) text('Repo to pull', placeholder: 'owner/repo'));
        if ($repo === '') {
            return;
        }
        $count = spin(fn (): int => $this->workspace->pull([$repo]), 'Pulling '.$repo);
        info('Pulled '.$count.' discussion(s) from '.$repo.'.');
    }

    private function report(string $file, PushResult $result): void
    {
        $lines = [];
        foreach ($result->applied as $a) {
            $lines[] = '✓ '.$a;
        }
        foreach ($result->created as $c) {
            $lines[] = '+ '.$c;
        }
        foreach ($result->conflicts as $c) {
            $lines[] = '! conflict: '.$c;
        }
        foreach ($result->errors as $e) {
            $lines[] = '✗ '.$e;
        }
        $message = $this->rel($file)."\n".implode("\n", $lines);
        $result->clean() ? info($message) : warning($message);
    }

    /**
     * @param  list<string>  $files
     * @return list<string>
     */
    private function pending(array $files): array
    {
        $out = [];
        foreach ($files as $file) {
            if (! $this->workspace->planFor($file)->isEmpty()) {
                $out[] = $file;
            }
        }

        return $out;
    }

    private function rel(string $file): string
    {
        $prefix = rtrim($this->dir, '/').'/';

        return str_starts_with($file, $prefix) ? substr($file, strlen($prefix)) : $file;
    }
}
