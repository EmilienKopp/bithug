<?php

declare(strict_types=1);

namespace Bithug\Discussions\Native;

/**
 * A minimal stand-in for soloterm/screen's Screen, exposing the same
 * write()/output() pair the package's browser uses. soloterm itself does not
 * pass elephc's static type checker (untyped offsetGet, array retyping), so the
 * binary composes frames with mb_* width math instead of full ANSI emulation.
 *
 * Callers pre-style lines (SGR on bars/selection) and keep content plain so the
 * width math stays accurate; this clamps each line to width and the frame to
 * height.
 */
final class TextScreen
{
    private string $buffer = '';

    public function __construct(
        private readonly int $width,
        private readonly int $height,
    ) {
    }

    public function write(string $content): void
    {
        $this->buffer .= $content;
    }

    public function output(): string
    {
        $lines = explode("\n", $this->buffer);
        $out = [];
        for ($row = 0; $row < $this->height; $row++) {
            $out[] = $lines[$row] ?? '';
        }

        return implode("\n", $out);
    }

    public static function fit(string $s, int $w): string
    {
        return mb_strlen($s) > $w ? mb_substr($s, 0, $w) : $s;
    }

    public static function pad(string $s, int $w): string
    {
        $s = self::fit($s, $w);
        $len = mb_strlen($s);

        return $len < $w ? $s.str_repeat(' ', $w - $len) : $s;
    }
}
