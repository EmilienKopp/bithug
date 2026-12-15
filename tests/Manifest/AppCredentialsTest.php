<?php

declare(strict_types=1);

namespace Bithug\Tests\Manifest;

use Bithug\Manifest\AppCredentials;
use PHPUnit\Framework\TestCase;

class AppCredentialsTest extends TestCase
{
    private function sample(): array
    {
        return [
            'id' => 123,
            'slug' => 'my-app',
            'name' => 'My App',
            'pem' => "-----BEGIN KEY-----\nabc\n-----END KEY-----\n",
            'webhook_secret' => 'whsec',
            'client_id' => 'Iv1.abc',
            'client_secret' => 'sekret',
            'html_url' => 'https://github.com/apps/my-app',
        ];
    }

    public function test_it_maps_the_conversion_response(): void
    {
        $creds = AppCredentials::fromArray($this->sample());

        $this->assertSame(123, $creds->id);
        $this->assertSame('my-app', $creds->slug);
        $this->assertSame('My App', $creds->name);
        $this->assertSame('whsec', $creds->webhookSecret);
        $this->assertSame('Iv1.abc', $creds->clientId);
        $this->assertSame('sekret', $creds->clientSecret);
        $this->assertSame('https://github.com/apps/my-app', $creds->htmlUrl);
        $this->assertSame($this->sample(), $creds->raw);
    }

    public function test_it_tolerates_a_sparse_response(): void
    {
        $creds = AppCredentials::fromArray(['id' => 5, 'pem' => 'x']);

        $this->assertSame(5, $creds->id);
        $this->assertSame('', $creds->slug);
        $this->assertNull($creds->webhookSecret);
        $this->assertNull($creds->clientId);
        $this->assertNull($creds->htmlUrl);
    }

    public function test_to_env_escapes_the_pem_and_includes_the_secret(): void
    {
        $env = AppCredentials::fromArray($this->sample())->toEnv();

        $this->assertSame('123', $env['BITHUG_APP_ID']);
        $this->assertSame('-----BEGIN KEY-----\nabc\n-----END KEY-----', $env['BITHUG_PRIVATE_KEY']);
        $this->assertStringNotContainsString("\n", $env['BITHUG_PRIVATE_KEY']);
        $this->assertSame('whsec', $env['BITHUG_WEBHOOK_SECRET']);
    }

    public function test_to_env_omits_an_absent_webhook_secret(): void
    {
        $env = AppCredentials::fromArray(['id' => 1, 'pem' => 'x'])->toEnv();

        $this->assertArrayNotHasKey('BITHUG_WEBHOOK_SECRET', $env);
    }
}
