<?php

declare(strict_types=1);

namespace Bithug\Support;

/**
 * Reads and upserts KEY=VALUE lines in a .env file. Existing keys are replaced
 * in place; new keys are appended. Only touches the lines it owns, so the rest
 * of the file is left exactly as the user wrote it.
 */
final class EnvFile
{
    public function __construct(private readonly string $path)
    {
    }

    /**
     * @return array<string, string>
     */
    public function read(): array
    {
        if (! is_file($this->path)) {
            return [];
        }

        $values = [];

        foreach (file($this->path, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $line = trim($line);

            if ($line === '' || str_starts_with($line, '#') || ! str_contains($line, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $line, 2);
            $values[trim($key)] = $this->unquote(trim($value));
        }

        return $values;
    }

    /**
     * @param  array<string, string>  $values
     */
    public function upsert(array $values): void
    {
        $contents = is_file($this->path) ? (string) file_get_contents($this->path) : '';
        $lines = $contents === '' ? [] : explode("\n", rtrim($contents, "\n"));

        foreach ($values as $key => $value) {
            $line = $key.'='.$this->quote($value);
            $replaced = false;

            foreach ($lines as $i => $existing) {
                if (preg_match('/^\s*'.preg_quote($key, '/').'\s*=/', $existing) === 1) {
                    $lines[$i] = $line;
                    $replaced = true;
                    break;
                }
            }

            if (! $replaced) {
                $lines[] = $line;
            }
        }

        file_put_contents($this->path, implode("\n", $lines)."\n");
    }

    private function quote(string $value): string
    {
        if ($value === '' || preg_match('/[\s"#=]/', $value) === 1) {
            return '"'.str_replace('"', '\"', $value).'"';
        }

        return $value;
    }

    private function unquote(string $value): string
    {
        if (strlen($value) >= 2 && $value[0] === '"' && str_ends_with($value, '"')) {
            return str_replace('\"', '"', substr($value, 1, -1));
        }

        return $value;
    }
}
