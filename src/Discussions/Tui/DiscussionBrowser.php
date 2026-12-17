<?php

declare(strict_types=1);

namespace Bithug\Discussions\Tui;

use Bithug\Discussions\Discussion;
use Bithug\Discussions\Mirror;
use SoloTerm\Screen\Screen;
use Throwable;

/**
 * Full-screen discussion browser. Navigation and keys live here; soloterm's
 * {@see Screen} is the compositor that clamps each frame to the viewport so a
 * long title or wide glyph can never corrupt the terminal.
 *
 * List: ↑/↓ (or j/k) move · enter open · m mirror one · a mirror all · q quit.
 * Detail: ↑/↓ scroll · u/d half-page · esc/← back.
 */
final class DiscussionBrowser
{
    private const RESET = "\e[0m";

    /** @var list<array{repo: string, discussion: Discussion}> */
    private array $items;

    private int $selected = 0;

    private string $mode = 'list';

    private int $scroll = 0;

    private string $status = '';

    /**
     * @param  array<string, list<Discussion>>  $byRepo  keyed by "owner/repo"
     */
    public function __construct(
        array $byRepo,
        private readonly string $baseDir,
        private readonly Mirror $mirror = new Mirror(),
        private readonly Terminal $terminal = new Terminal(),
    ) {
        $this->items = [];
        foreach ($byRepo as $repo => $discussions) {
            foreach ($discussions as $discussion) {
                $this->items[] = ['repo' => $repo, 'discussion' => $discussion];
            }
        }
    }

    public static function available(): bool
    {
        return class_exists(Screen::class);
    }

    public function run(): void
    {
        if ($this->items === []) {
            return;
        }

        $this->terminal->enterRaw();
        try {
            while (true) {
                $this->paint();
                if (! $this->handle($this->terminal->readKey())) {
                    break;
                }
            }
        } finally {
            $this->terminal->restore();
        }
    }

    private function handle(string $key): bool
    {
        if ($key === 'q') {
            return false;
        }

        if ($this->mode === 'detail') {
            return $this->handleDetail($key);
        }

        switch ($key) {
            case Terminal::KEY_UP:
            case 'k':
                $this->selected = max(0, $this->selected - 1);
                break;
            case Terminal::KEY_DOWN:
            case 'j':
                $this->selected = min(count($this->items) - 1, $this->selected + 1);
                break;
            case Terminal::KEY_ENTER:
            case Terminal::KEY_RIGHT:
                $this->mode = 'detail';
                $this->scroll = 0;
                break;
            case 'm':
                $this->mirrorCurrent();
                break;
            case 'a':
                $this->mirrorAll();
                break;
        }

        return true;
    }

    private function handleDetail(string $key): bool
    {
        [$cols, $rows] = $this->terminal->size();
        $page = max(1, intdiv($rows - 4, 2));

        switch ($key) {
            case Terminal::KEY_ESC:
            case Terminal::KEY_LEFT:
                $this->mode = 'list';
                break;
            case Terminal::KEY_UP:
            case 'k':
                $this->scroll = max(0, $this->scroll - 1);
                break;
            case Terminal::KEY_DOWN:
            case 'j':
                $this->scroll++;
                break;
            case 'u':
                $this->scroll = max(0, $this->scroll - $page);
                break;
            case 'd':
                $this->scroll += $page;
                break;
            case 'm':
                $this->mirrorCurrent();
                break;
        }

        return true;
    }

    private function mirrorCurrent(): void
    {
        $item = $this->items[$this->selected];
        try {
            $path = $this->mirror->write($this->baseDir, $this->repoDir($item['repo']), $item['discussion']);
            $this->status = 'Mirrored → '.$path;
        } catch (Throwable $e) {
            $this->status = 'Error: '.$e->getMessage();
        }
    }

    private function mirrorAll(): void
    {
        $count = 0;
        foreach ($this->items as $item) {
            try {
                $this->mirror->write($this->baseDir, $this->repoDir($item['repo']), $item['discussion']);
                $count++;
            } catch (Throwable $e) {
                $this->status = 'Error: '.$e->getMessage();

                return;
            }
        }
        $this->status = 'Mirrored '.$count.' discussion(s) → '.$this->baseDir.'/';
    }

    private function repoDir(string $repo): string
    {
        $slash = strrpos($repo, '/');

        return $slash === false ? $repo : substr($repo, $slash + 1);
    }

    private function paint(): void
    {
        [$cols, $rows] = $this->terminal->size();
        $lines = $this->mode === 'detail'
            ? $this->detailFrame($cols, $rows)
            : $this->listFrame($cols, $rows);

        $screen = new Screen($cols, $rows);
        $screen->write(implode("\n", $lines));
        fwrite(STDOUT, "\e[H".$screen->output());
    }

    /**
     * @return list<string>
     */
    private function listFrame(int $cols, int $rows): array
    {
        $lines = [$this->bar('bithug · discussions ('.count($this->items).')', $cols)];
        $body = $rows - 2;

        $rendered = [];
        $selectedRow = 0;
        $lastRepo = null;
        foreach ($this->items as $i => $item) {
            if ($item['repo'] !== $lastRepo) {
                $rendered[] = "\e[2m".$this->fit($item['repo'], $cols).self::RESET;
                $lastRepo = $item['repo'];
            }
            if ($i === $this->selected) {
                $selectedRow = count($rendered);
            }
            $rendered[] = $this->itemLine($item['discussion'], $i === $this->selected, $cols);
        }

        $start = $this->window($selectedRow, count($rendered), $body);
        for ($row = 0; $row < $body; $row++) {
            $lines[] = $rendered[$start + $row] ?? '';
        }

        $lines[] = $this->statusBar(
            $this->status !== '' ? $this->status : '↑/↓ move · enter open · m mirror · a mirror-all · q quit',
            $cols,
        );

        return $lines;
    }

    private function itemLine(Discussion $d, bool $selected, int $cols): string
    {
        $cat = $d->category !== '' ? ' ['.$d->category.']' : '';
        $comments = $d->commentTotal > 0 ? ' · '.$d->commentTotal.'c' : '';
        $text = sprintf('  #%d  %s%s%s', $d->number, $d->title, $comments, $cat);
        $text = $this->pad($text, $cols);

        return $selected ? "\e[7m".$text.self::RESET : $text;
    }

    /**
     * @return list<string>
     */
    private function detailFrame(int $cols, int $rows): array
    {
        $d = $this->items[$this->selected]['discussion'];
        $width = max(20, $cols - 2);

        $content = $this->detailLines($d, $width);
        $body = $rows - 3;
        $max = max(0, count($content) - $body);
        $this->scroll = min($this->scroll, $max);

        $lines = [$this->bar(sprintf('#%d  %s', $d->number, $d->title), $cols)];
        $meta = sprintf('%s · %s · %s', $d->author, $d->category !== '' ? $d->category : 'uncategorized', $d->updatedAt);
        $lines[] = "\e[2m".$this->fit(' '.$meta, $cols).self::RESET;

        for ($row = 0; $row < $body; $row++) {
            $line = $content[$this->scroll + $row] ?? '';
            $lines[] = $line === '' ? '' : ' '.$line;
        }

        $pos = $max > 0 ? sprintf('%d%%', (int) round($this->scroll / $max * 100)) : 'all';
        $lines[] = $this->statusBar(
            ($this->status !== '' ? $this->status.'  ·  ' : '').'↑/↓ scroll · u/d page · m mirror · esc back  ['.$pos.']',
            $cols,
        );

        return $lines;
    }

    /**
     * @return list<string>
     */
    private function detailLines(Discussion $d, int $width): array
    {
        $lines = $this->wrap($d->body, $width);

        if ($d->comments !== []) {
            $lines[] = '';
            $lines[] = "\e[1m── Comments ──".self::RESET;
            foreach ($d->comments as $c) {
                $marker = $c->isAnswer ? ' ✅' : '';
                $lines[] = '';
                $lines[] = "\e[36m".$c->author.self::RESET."\e[2m · ".$c->createdAt.self::RESET.$marker;
                foreach ($this->wrap($c->body, $width) as $l) {
                    $lines[] = $l;
                }
                foreach ($c->replies as $reply) {
                    $lines[] = "  \e[2m↳ ".$reply->author.' · '.$reply->createdAt.self::RESET;
                    foreach ($this->wrap($reply->body, $width - 2) as $l) {
                        $lines[] = '  '.$l;
                    }
                }
            }
        }

        return $lines;
    }

    private function window(int $selected, int $total, int $height): int
    {
        if ($total <= $height) {
            return 0;
        }
        $start = $selected - intdiv($height, 2);

        return max(0, min($start, $total - $height));
    }

    /**
     * @return list<string>
     */
    private function wrap(string $text, int $width): array
    {
        $out = [];
        foreach (explode("\n", str_replace("\r", '', $text)) as $para) {
            if ($para === '') {
                $out[] = '';

                continue;
            }
            foreach (explode("\n", wordwrap($para, $width, "\n", true)) as $line) {
                $out[] = $line;
            }
        }

        return $out;
    }

    private function bar(string $text, int $cols): string
    {
        return "\e[1;44m".$this->pad(' '.$text, $cols).self::RESET;
    }

    private function statusBar(string $text, int $cols): string
    {
        return "\e[44m".$this->pad(' '.$text, $cols).self::RESET;
    }

    private function pad(string $text, int $width): string
    {
        $text = $this->fit($text, $width);
        $len = mb_strlen($text);

        return $len < $width ? $text.str_repeat(' ', $width - $len) : $text;
    }

    private function fit(string $text, int $width): string
    {
        return mb_strlen($text) > $width ? mb_substr($text, 0, $width) : $text;
    }
}
