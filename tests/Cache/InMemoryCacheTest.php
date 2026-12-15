<?php

declare(strict_types=1);

namespace Bithug\Tests\Cache;

use Bithug\Cache\InMemoryCache;
use DateInterval;
use PHPUnit\Framework\TestCase;

class InMemoryCacheTest extends TestCase
{
    public function test_it_stores_and_returns_a_value(): void
    {
        $cache = new InMemoryCache();
        $cache->set('k', 'v');

        $this->assertSame('v', $cache->get('k'));
        $this->assertTrue($cache->has('k'));
    }

    public function test_it_returns_the_default_for_a_missing_key(): void
    {
        $cache = new InMemoryCache();

        $this->assertSame('fallback', $cache->get('missing', 'fallback'));
        $this->assertFalse($cache->has('missing'));
    }

    public function test_it_treats_a_null_value_as_present(): void
    {
        $cache = new InMemoryCache();
        $cache->set('k', null);

        $this->assertTrue($cache->has('k'));
        $this->assertNull($cache->get('k', 'fallback'));
    }

    public function test_it_expires_a_value_once_its_ttl_has_passed(): void
    {
        $cache = new InMemoryCache();
        $cache->set('k', 'v', -1);

        $this->assertSame('default', $cache->get('k', 'default'));
        $this->assertFalse($cache->has('k'));
    }

    public function test_it_accepts_a_date_interval_ttl(): void
    {
        $cache = new InMemoryCache();
        $cache->set('k', 'v', new DateInterval('PT1H'));

        $this->assertSame('v', $cache->get('k'));
    }

    public function test_it_deletes_and_clears(): void
    {
        $cache = new InMemoryCache();
        $cache->set('a', 1);
        $cache->set('b', 2);

        $cache->delete('a');
        $this->assertFalse($cache->has('a'));
        $this->assertTrue($cache->has('b'));

        $cache->clear();
        $this->assertFalse($cache->has('b'));
    }

    public function test_it_handles_multiple_operations(): void
    {
        $cache = new InMemoryCache();
        $cache->setMultiple(['a' => 1, 'b' => 2]);

        $this->assertSame(['a' => 1, 'b' => 2], $cache->getMultiple(['a', 'b']));

        $cache->deleteMultiple(['a', 'b']);
        $this->assertSame(['a' => null, 'b' => null], $cache->getMultiple(['a', 'b']));
    }
}
