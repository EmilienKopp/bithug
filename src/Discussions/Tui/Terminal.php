<?php

declare(strict_types=1);

namespace Bithug\Discussions\Tui;

/**
 * Thin wrapper over the controlling tty: raw-mode input, key decoding, size,
 * and the alternate-screen/cursor escapes a full-screen TUI needs. soloterm's
 * Screen composes frames; this handles everything it deliberately does not
 * (input and terminal state).
 */
final class Terminal
{
    public const KEY_UP = 'up';
    public const KEY_DOWN = 'down';
    public const KEY_LEFT = 'left';
    public const KEY_RIGHT = 'right';
    public const KEY_ENTER = 'enter';
    public const KEY_ESC = 'esc';

    private string $savedStty = '';

    private bool $active = false;

    public function supported(): bool
    {
        return function_exists('stream_isatty')
            && @stream_isatty(STDIN)
            && @stream_isatty(STDOUT)
            && $this->stty('-g') !== null;
    }

    public function enterRaw(): void
    {
        $saved = $this->stty('-g');
        $this->savedStty = $saved ?? '';
        $this->stty('-icanon -echo min 1 time 0');
        // Alternate screen buffer + hidden cursor.
        fwrite(STDOUT, "\e[?1049h\e[?25l");
        $this->active = true;
    }

    public function restore(): void
    {
        if (! $this->active) {
            return;
        }
        fwrite(STDOUT, "\e[?25h\e[?1049l");
        if ($this->savedStty !== '') {
            $this->stty($this->savedStty);
        } else {
            $this->stty('sane');
        }
        $this->active = false;
    }

    /**
     * @return array{int, int} [cols, rows]
     */
    public function size(): array
    {
        $out = $this->stty('size');
        if ($out !== null && preg_match('/(\d+)\s+(\d+)/', $out, $m) === 1) {
            return [max(20, (int) $m[2]), max(6, (int) $m[1])];
        }

        return [80, 24];
    }

    /**
     * Blocking read of one logical keypress, decoded to a KEY_* constant or the
     * raw character (e.g. 'q', 'j', 'm').
     */
    public function readKey(): string
    {
        $char = fread(STDIN, 1);
        if ($char === false || $char === '') {
            return self::KEY_ESC;
        }

        if ($char !== "\e") {
            return match ($char) {
                "\n", "\r" => self::KEY_ENTER,
                default => $char,
            };
        }

        // Escape sequence: read the rest of a CSI arrow, if any.
        $seq = $this->readPending(2);
        return match ($seq) {
            '[A' => self::KEY_UP,
            '[B' => self::KEY_DOWN,
            '[C' => self::KEY_RIGHT,
            '[D' => self::KEY_LEFT,
            default => self::KEY_ESC,
        };
    }

    private function readPending(int $bytes): string
    {
        $read = [STDIN];
        $write = $except = [];
        // A bare ESC has no follow-on bytes; do not block waiting for them.
        if (@stream_select($read, $write, $except, 0, 2000) < 1) {
            return '';
        }
        $out = fread(STDIN, $bytes);

        return $out === false ? '' : $out;
    }

    private function stty(string $args): ?string
    {
        $out = @shell_exec('stty '.$args.' 2>/dev/null');

        return is_string($out) ? trim($out) : null;
    }
}
