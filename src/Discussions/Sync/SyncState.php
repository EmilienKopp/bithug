<?php

declare(strict_types=1);

namespace Bithug\Discussions\Sync;

use Bithug\Discussions\Discussion;

/**
 * The sidecar that records, per editable object, the body as it was at pull
 * time. It is the "index" to the markdown's "working tree": push compares the
 * local edit and the current remote against this baseline to tell a real edit
 * from an untouched file, and to detect a remote that moved underneath you.
 *
 * Stored as `<file>.sync.json` next to each discussion markdown file.
 */
final class SyncState
{
    /**
     * @param  array<string, string>  $baselines  node id => canonical-body sha1
     */
    public function __construct(
        public readonly string $discussion,
        public readonly string $repo,
        public readonly int $number,
        public readonly string $pulledAt,
        private array $baselines = [],
    ) {
    }

    public static function sidecarPath(string $mdPath): string
    {
        return $mdPath.'.sync.json';
    }

    public static function fromDiscussion(Discussion $d, string $repo): self
    {
        $state = new self($d->id, $repo, $d->number, $d->updatedAt);
        if ($d->viewerDidAuthor && $d->id !== '') {
            $state->set($d->id, $d->body);
        }
        foreach ($d->comments as $c) {
            if ($c->viewerDidAuthor && $c->id !== '') {
                $state->set($c->id, $c->body);
            }
            foreach ($c->replies as $r) {
                if ($r->viewerDidAuthor && $r->id !== '') {
                    $state->set($r->id, $r->body);
                }
            }
        }

        return $state;
    }

    public static function read(string $mdPath): ?self
    {
        $path = self::sidecarPath($mdPath);
        if (! is_file($path)) {
            return null;
        }
        $data = json_decode((string) file_get_contents($path), true);
        if (! is_array($data)) {
            return null;
        }

        /** @var array<string, string> $baselines */
        $baselines = is_array($data['baselines'] ?? null) ? $data['baselines'] : [];

        return new self(
            (string) ($data['discussion'] ?? ''),
            (string) ($data['repo'] ?? ''),
            (int) ($data['number'] ?? 0),
            (string) ($data['pulledAt'] ?? ''),
            $baselines,
        );
    }

    public function write(string $mdPath): void
    {
        file_put_contents(self::sidecarPath($mdPath), json_encode([
            'discussion' => $this->discussion,
            'repo' => $this->repo,
            'number' => $this->number,
            'pulledAt' => $this->pulledAt,
            'baselines' => $this->baselines,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    public function set(string $id, string $body): void
    {
        $this->baselines[$id] = self::hash($body);
    }

    public function baseline(string $id): ?string
    {
        return $this->baselines[$id] ?? null;
    }

    /**
     * True when the given text differs from what was pulled for this id.
     */
    public function changed(string $id, string $body): bool
    {
        return $this->baseline($id) !== self::hash($body);
    }

    public static function hash(string $body): string
    {
        return sha1(self::canon($body));
    }

    public static function canon(string $body): string
    {
        return trim(str_replace("\r", '', $body), "\n");
    }
}
