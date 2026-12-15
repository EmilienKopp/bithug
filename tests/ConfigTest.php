<?php

declare(strict_types=1);

namespace Bithug\Tests;

use Bithug\Config;
use PHPUnit\Framework\TestCase;

class ConfigTest extends TestCase
{
    public function test_it_defaults_to_installation_auth(): void
    {
        $config = new Config();

        $this->assertSame('installation', $config->auth);
        $this->assertSame('https://api.github.com', $config->apiUrl);
        $this->assertSame('bithug', $config->cachePrefix);
        $this->assertSame(60, $config->leeway);
    }

    public function test_it_reads_a_nested_array(): void
    {
        $config = Config::fromArray([
            'auth' => 'installation',
            'app' => ['id' => '1', 'private_key' => 'key', 'installation_id' => 42],
            'pat' => 'ghp_x',
            'api_url' => 'https://ghe.example.com/api/v3',
            'cache' => ['prefix' => 'app', 'leeway' => 30],
        ]);

        $this->assertSame('installation', $config->auth);
        $this->assertSame('1', $config->appId);
        $this->assertSame('key', $config->privateKey);
        $this->assertSame(42, $config->installationId);
        $this->assertSame('ghp_x', $config->pat);
        $this->assertSame('https://ghe.example.com/api/v3', $config->apiUrl);
        $this->assertSame('app', $config->cachePrefix);
        $this->assertSame(30, $config->leeway);
    }

    public function test_it_falls_back_to_defaults_on_an_empty_array(): void
    {
        $config = Config::fromArray([]);

        $this->assertSame('installation', $config->auth);
        $this->assertNull($config->appId);
        $this->assertNull($config->installationId);
        $this->assertSame('https://api.github.com', $config->apiUrl);
    }

    public function test_it_reads_from_the_environment(): void
    {
        $vars = [
            'BITHUG_AUTH' => 'pat',
            'BITHUG_APP_ID' => '7',
            'BITHUG_PRIVATE_KEY' => 'pem',
            'BITHUG_INSTALLATION_ID' => '99',
            'BITHUG_TOKEN' => 'ghp_env',
            'BITHUG_API_URL' => 'https://ghe.example.com/api/v3',
            'BITHUG_CACHE_PREFIX' => 'envprefix',
            'BITHUG_CACHE_LEEWAY' => '15',
        ];

        foreach ($vars as $key => $value) {
            putenv("$key=$value");
        }

        try {
            $config = Config::fromEnv();

            $this->assertSame('pat', $config->auth);
            $this->assertSame('7', $config->appId);
            $this->assertSame('pem', $config->privateKey);
            $this->assertSame('99', $config->installationId);
            $this->assertSame('ghp_env', $config->pat);
            $this->assertSame('https://ghe.example.com/api/v3', $config->apiUrl);
            $this->assertSame('envprefix', $config->cachePrefix);
            $this->assertSame(15, $config->leeway);
        } finally {
            foreach (array_keys($vars) as $key) {
                putenv($key);
            }
        }
    }

    public function test_it_uses_defaults_when_the_environment_is_empty(): void
    {
        $config = Config::fromEnv();

        $this->assertSame('installation', $config->auth);
        $this->assertSame('https://api.github.com', $config->apiUrl);
        $this->assertSame('bithug', $config->cachePrefix);
        $this->assertSame(60, $config->leeway);
    }
}
