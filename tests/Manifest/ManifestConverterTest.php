<?php

declare(strict_types=1);

namespace Bithug\Tests\Manifest;

use Bithug\Exceptions\TokenExchangeException;
use Bithug\Manifest\ManifestConverter;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

class ManifestConverterTest extends TestCase
{
    private function converter(Response $response): ManifestConverter
    {
        return new ManifestConverter(
            apiUrl: 'https://api.github.com',
            http: new Client(['handler' => HandlerStack::create(new MockHandler([$response]))]),
            requestFactory: new HttpFactory(),
        );
    }

    public function test_it_converts_a_code_into_credentials(): void
    {
        $credentials = $this->converter(new Response(201, [], json_encode([
            'id' => 123,
            'slug' => 'my-app',
            'name' => 'My App',
            'pem' => "-----BEGIN RSA PRIVATE KEY-----\nabc\n-----END RSA PRIVATE KEY-----",
            'webhook_secret' => 'whsec',
            'client_id' => 'Iv1.abc',
            'client_secret' => 'secret',
            'html_url' => 'https://github.com/apps/my-app',
        ])))->convert('temp-code');

        $this->assertSame(123, $credentials->id);
        $this->assertSame('my-app', $credentials->slug);
        $this->assertSame('whsec', $credentials->webhookSecret);
        $this->assertSame('Iv1.abc', $credentials->clientId);

        $env = $credentials->toEnv();
        $this->assertSame('123', $env['BITHUG_APP_ID']);
        $this->assertStringNotContainsString("\n", $env['BITHUG_PRIVATE_KEY']);
        $this->assertSame('whsec', $env['BITHUG_WEBHOOK_SECRET']);
    }

    public function test_it_throws_when_github_rejects_the_conversion(): void
    {
        $this->expectException(TokenExchangeException::class);

        $this->converter(new Response(422, [], 'Unprocessable'))->convert('bad');
    }
}
