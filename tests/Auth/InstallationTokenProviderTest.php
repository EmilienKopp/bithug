<?php

declare(strict_types=1);

namespace Bithug\Tests\Auth;

use Bithug\Auth\AppJwtFactory;
use Bithug\Auth\InstallationTokenProvider;
use Bithug\Cache\InMemoryCache;
use Bithug\Exceptions\MissingCredentialsException;
use Bithug\Exceptions\TokenExchangeException;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

class InstallationTokenProviderTest extends TestCase
{
    private AppJwtFactory $jwt;

    protected function setUp(): void
    {
        $resource = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        openssl_pkey_export($resource, $pem);

        $this->jwt = new AppJwtFactory('12345', $pem);
    }

    /**
     * @param  Response[]  $responses
     */
    private function provider(array $responses, InMemoryCache $cache): InstallationTokenProvider
    {
        $mock = new MockHandler($responses);

        return new InstallationTokenProvider(
            jwt: $this->jwt,
            cache: $cache,
            installationId: 42,
            http: new Client(['handler' => HandlerStack::create($mock)]),
            requestFactory: new HttpFactory(),
        );
    }

    public function test_it_exchanges_the_jwt_for_an_installation_token(): void
    {
        $expiresAt = gmdate('Y-m-d\TH:i:s\Z', time() + 3600);

        $provider = $this->provider([
            new Response(201, [], json_encode(['token' => 'ghs_secret', 'expires_at' => $expiresAt])),
        ], new InMemoryCache());

        $this->assertSame('ghs_secret', $provider->token());
    }

    public function test_it_serves_the_cached_token_without_a_second_exchange(): void
    {
        $expiresAt = gmdate('Y-m-d\TH:i:s\Z', time() + 3600);
        $cache = new InMemoryCache();

        // Only one response queued; a second HTTP call would make MockHandler throw.
        $provider = $this->provider([
            new Response(201, [], json_encode(['token' => 'ghs_first', 'expires_at' => $expiresAt])),
        ], $cache);

        $this->assertSame('ghs_first', $provider->token());
        $this->assertSame('ghs_first', $provider->token());
    }

    public function test_it_throws_when_github_rejects_the_exchange(): void
    {
        $provider = $this->provider([
            new Response(404, [], 'Not Found'),
        ], new InMemoryCache());

        $this->expectException(TokenExchangeException::class);
        $provider->token();
    }

    public function test_it_throws_without_an_installation_id(): void
    {
        $provider = new InstallationTokenProvider(
            jwt: $this->jwt,
            cache: new InMemoryCache(),
            installationId: null,
            http: new Client(['handler' => HandlerStack::create(new MockHandler())]),
            requestFactory: new HttpFactory(),
        );

        $this->expectException(MissingCredentialsException::class);
        $provider->token();
    }
}
