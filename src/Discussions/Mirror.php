<?php

declare(strict_types=1);

namespace Bithug\Discussions;

use RuntimeException;

/**
 * Writes rendered discussions to disk under `<baseDir>/<repo>/<number>-<slug>.md`.
 * One-way GitHub -> local and idempotent: re-running overwrites in place.
 */
final class Mirror
{
    public function __construct(
        private readonly MarkdownRenderer $renderer = new MarkdownRenderer(),
    ) {
    }

    public function path(string $baseDir, string $repo, Discussion $discussion): string
    {
        return rtrim($baseDir, '/').'/'.$repo.'/'.$discussion->filename();
    }

    /**
     * Mirror one discussion. Returns the path written.
     */
    public function write(string $baseDir, string $repo, Discussion $discussion): string
    {
        $path = $this->path($baseDir, $repo, $discussion);
        $dir = dirname($path);

        if (! is_dir($dir) && ! @mkdir($dir, 0o755, true) && ! is_dir($dir)) {
            throw new RuntimeException('Could not create directory: '.$dir);
        }

        if (file_put_contents($path, $this->renderer->render($discussion)) === false) {
            throw new RuntimeException('Could not write file: '.$path);
        }

        return $path;
    }
}
