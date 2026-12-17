<?php

declare(strict_types=1);

namespace Bithug\Discussions\Native;

use Bithug\Discussions\Discussion;
use Bithug\Discussions\MarkdownRenderer;
use Bithug\Discussions\Mirror;

/**
 * The native TUI. Mirrors the package's DiscussionBrowser (list + scrollable
 * detail + mirror keys) but composes frames with {@see TextScreen} instead of
 * soloterm, and reads the keyboard via stty raw mode. Reuses the real
 * {@see MarkdownRenderer} and {@see Mirror} for output.
 *
 * Keys — list: ↑/↓ move, enter open, m mirror, a mirror-all, q quit.
 *        detail: ↑/↓ scroll, m mirror, esc back, q quit.
 */
final class Browser
{
    /** @var list<array{repo: string, d: Discussion}> */
    private array $items = [];

    private int $sel = 0;

    private string $mode = 'list';

    private int $scroll = 0;

    private string $status = '';

    /**
     * @param  array<string, list<Discussion>>  $byRepo
     */
    public function __construct(
        array $byRepo,
        private readonly string $dir,
        private readonly Mirror $mirror = new Mirror(),
        private readonly MarkdownRenderer $renderer = new MarkdownRenderer(),
    ) {
        foreach ($byRepo as $repo => $list) {
            foreach ($list as $d) {
                $this->items[] = ['repo' => $repo, 'd' => $d];
            }
        }
    }

    public function run(): int
    {
        if ($this->items === []) {
            return 0;
        }
        $saved = $this->rawOn();
        while ($this->tick()) {
        }
        $this->rawOff($saved);

        return 0;
    }

    private function tick(): bool
    {
        [$cols, $rows] = $this->size();
        $frame = $this->mode === 'detail' ? $this->detail($cols, $rows) : $this->list($cols, $rows);

        $screen = new TextScreen($cols, $rows);
        $screen->write(implode("\n", $frame));
        fwrite(STDOUT, "\e[H".$screen->output());

        $key = $this->readKey();
        if ($key === 'q') {
            return false;
        }
        $this->status = '';
        $this->mode === 'detail' ? $this->onDetailKey($key) : $this->onListKey($key);

        return true;
    }

    private function onListKey(string $key): void
    {
        if ($key === 'up' || $key === 'k') {
            $this->sel = max(0, $this->sel - 1);
        } elseif ($key === 'down' || $key === 'j') {
            $this->sel = min(count($this->items) - 1, $this->sel + 1);
        } elseif ($key === 'enter' || $key === 'right') {
            $this->mode = 'detail';
            $this->scroll = 0;
        } elseif ($key === 'm') {
            $this->mirrorCurrent();
        } elseif ($key === 'a') {
            $n = 0;
            foreach ($this->items as $it) {
                $this->mirror->write($this->dir, $this->repoDir($it['repo']), $it['d']);
                $n++;
            }
            $this->status = 'Mirrored '.$n.' -> '.$this->dir.'/';
        }
    }

    private function onDetailKey(string $key): void
    {
        if ($key === 'esc' || $key === 'left') {
            $this->mode = 'list';
        } elseif ($key === 'up' || $key === 'k') {
            $this->scroll = max(0, $this->scroll - 1);
        } elseif ($key === 'down' || $key === 'j') {
            $this->scroll++;
        } elseif ($key === 'm') {
            $this->mirrorCurrent();
        }
    }

    private function mirrorCurrent(): void
    {
        $it = $this->items[$this->sel];
        $this->status = 'Mirrored -> '.$this->mirror->write($this->dir, $this->repoDir($it['repo']), $it['d']);
    }

    /**
     * @return list<string>
     */
    private function list(int $cols, int $rows): array
    {
        $rendered = [];
        $selRow = 0;
        $lastRepo = '';
        foreach ($this->items as $i => $it) {
            if ($it['repo'] !== $lastRepo) {
                $rendered[] = "\e[2m".TextScreen::pad($it['repo'], $cols)."\e[0m";
                $lastRepo = $it['repo'];
            }
            if ($i === $this->sel) {
                $selRow = count($rendered);
            }
            $d = $it['d'];
            $ct = $d->commentTotal > 0 ? ' · '.$d->commentTotal.'c' : '';
            $cat = $d->category !== '' ? ' ['.$d->category.']' : '';
            $text = TextScreen::pad('  #'.$d->number.'  '.$d->title.$ct.$cat, $cols);
            $rendered[] = $i === $this->sel ? "\e[7m".$text."\e[0m" : $text;
        }

        $bodyH = $rows - 2;
        $start = count($rendered) <= $bodyH ? 0 : max(0, min($selRow - intdiv($bodyH, 2), count($rendered) - $bodyH));
        $frame = ["\e[1;44m".TextScreen::pad(' bithug · discussions ('.count($this->items).')', $cols)."\e[0m"];
        for ($i = 0; $i < $bodyH; $i++) {
            $frame[] = $rendered[$start + $i] ?? '';
        }
        $hint = $this->status !== '' ? $this->status : '↑/↓ move · enter open · m mirror · a mirror-all · q quit';
        $frame[] = "\e[44m".TextScreen::pad(' '.$hint, $cols)."\e[0m";

        return $frame;
    }

    /**
     * @return list<string>
     */
    private function detail(int $cols, int $rows): array
    {
        $d = $this->items[$this->sel]['d'];
        $content = $this->detailLines($d, max(20, $cols - 2));
        $body = $rows - 3;
        $max = max(0, count($content) - $body);
        if ($this->scroll > $max) {
            $this->scroll = $max;
        }

        $frame = ["\e[1;44m".TextScreen::pad(' #'.$d->number.'  '.$d->title, $cols)."\e[0m"];
        $cat = $d->category !== '' ? $d->category : 'uncategorized';
        $frame[] = "\e[2m".TextScreen::pad(' '.$d->author.' · '.$cat.' · '.$d->updatedAt, $cols)."\e[0m";
        for ($i = 0; $i < $body; $i++) {
            $line = $content[$this->scroll + $i] ?? '';
            $frame[] = $line === '' ? '' : ' '.TextScreen::fit($line, $cols - 1);
        }
        $hint = ($this->status !== '' ? $this->status.'  ·  ' : '').'↑/↓ scroll · m mirror · esc back · q quit';
        $frame[] = "\e[44m".TextScreen::pad(' '.$hint, $cols)."\e[0m";

        return $frame;
    }

    /**
     * @return list<string>
     */
    private function detailLines(Discussion $d, int $w): array
    {
        $lines = $this->wrap($d->body, $w);
        if ($d->comments !== []) {
            $lines[] = '';
            $lines[] = '-- Comments --';
            foreach ($d->comments as $c) {
                $lines[] = '';
                $lines[] = $c->author.' · '.$c->createdAt.($c->isAnswer ? '  [answer]' : '');
                foreach ($this->wrap($c->body, $w) as $l) {
                    $lines[] = $l;
                }
                foreach ($c->replies as $r) {
                    $lines[] = '  > '.$r->author.' · '.$r->createdAt;
                    foreach ($this->wrap($r->body, $w - 4) as $l) {
                        $lines[] = '  > '.$l;
                    }
                }
            }
        }

        return $lines;
    }

    /**
     * @return list<string>
     */
    private function wrap(string $text, int $w): array
    {
        $out = [];
        foreach (explode("\n", str_replace("\r", '', $text)) as $para) {
            if ($para === '') {
                $out[] = '';

                continue;
            }
            foreach (explode("\n", wordwrap($para, $w, "\n", true)) as $line) {
                $out[] = $line;
            }
        }

        return $out;
    }

    private function repoDir(string $repo): string
    {
        $slash = strrpos($repo, '/');

        return $slash === false ? $repo : substr($repo, $slash + 1);
    }

    /**
     * @return array{int, int} [cols, rows]
     */
    private function size(): array
    {
        $out = shell_exec('stty size 2>/dev/null');
        $m = [];
        if (is_string($out) && preg_match('/(\d+)\s+(\d+)/', $out, $m) === 1) {
            return [max(20, (int) $m[2]), max(6, (int) $m[1])];
        }

        return [80, 24];
    }

    private function rawOn(): string
    {
        $saved = shell_exec('stty -g 2>/dev/null');
        shell_exec('stty -icanon -echo min 1 time 0 2>/dev/null');
        fwrite(STDOUT, "\e[?1049h\e[?25l");

        return is_string($saved) ? trim($saved) : '';
    }

    private function rawOff(string $saved): void
    {
        fwrite(STDOUT, "\e[?25h\e[?1049l");
        shell_exec($saved !== '' ? 'stty '.$saved.' 2>/dev/null' : 'stty sane 2>/dev/null');
    }

    private function readKey(): string
    {
        $c = fread(STDIN, 1);
        if ($c === false || $c === '') {
            return 'esc';
        }
        if ($c !== "\e") {
            if ($c === "\n" || $c === "\r") {
                return 'enter';
            }

            return $c;
        }
        $r = [STDIN];
        $w = [];
        $e = [];
        if (@stream_select($r, $w, $e, 0, 2000) < 1) {
            return 'esc';
        }

        return match (fread(STDIN, 2)) {
            '[A' => 'up',
            '[B' => 'down',
            '[C' => 'right',
            '[D' => 'left',
            default => 'esc',
        };
    }
}
