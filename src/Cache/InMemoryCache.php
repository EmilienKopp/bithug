<?php

declare(strict_types=1);

namespace Bithug\Cache;

use DateInterval;
use Psr\SimpleCache\CacheInterface;

/**
 * A minimal PSR-16 cache for the zero-config case, scoped to the current
 * process. Real apps should pass their own store (Laravel's cache repository
 * is a PSR-16 cache); this just means bithug works before you wire one up.
 *
 * @internal
 */
final class InMemoryCache implements CacheInterface
{
    /** @var array<string, array{value: mixed, expires: int|null}> */
    private array $store = [];

    public function get(string $key, mixed $default = null): mixed
    {
        $entry = $this->store[$key] ?? null;

        if ($entry === null) {
            return $default;
        }

        if ($entry['expires'] !== null && $entry['expires'] <= time()) {
            unset($this->store[$key]);

            return $default;
        }

        return $entry['value'];
    }

    public function set(string $key, mixed $value, null|int|DateInterval $ttl = null): bool
    {
        $this->store[$key] = [
            'value' => $value,
            'expires' => $this->expiryFrom($ttl),
        ];

        return true;
    }

    public function delete(string $key): bool
    {
        unset($this->store[$key]);

        return true;
    }

    public function clear(): bool
    {
        $this->store = [];

        return true;
    }

    public function getMultiple(iterable $keys, mixed $default = null): iterable
    {
        $result = [];

        foreach ($keys as $key) {
            $result[$key] = $this->get($key, $default);
        }

        return $result;
    }

    public function setMultiple(iterable $values, null|int|DateInterval $ttl = null): bool
    {
        foreach ($values as $key => $value) {
            $this->set((string) $key, $value, $ttl);
        }

        return true;
    }

    public function deleteMultiple(iterable $keys): bool
    {
        foreach ($keys as $key) {
            $this->delete($key);
        }

        return true;
    }

    public function has(string $key): bool
    {
        return $this->get($key, $this) !== $this;
    }

    private function expiryFrom(null|int|DateInterval $ttl): ?int
    {
        if ($ttl === null) {
            return null;
        }

        if ($ttl instanceof DateInterval) {
            return (new \DateTimeImmutable())->add($ttl)->getTimestamp();
        }

        return time() + $ttl;
    }
}
