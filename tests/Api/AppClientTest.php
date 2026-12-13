<?php

declare(strict_types=1);

namespace Bithug\Tests\Api;

use Bithug\Api\AppClient;
use Bithug\Auth\AppJwtFactory;
use Bithug\Exceptions\TokenExchangeException;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

class AppClientTest extends TestCase
{
    private AppJwtFactory $jwt;

    protected function setUp(): void
    {
        openssl_pkey_export(openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]), $pem);

        $this->jwt = new AppJwtFactory('12345', $pem);
    }

    private function client(Response $response): AppClient
    {
        return new AppClient(
            $this->jwt,
            'https://api.github.com',
            new Client(['handler' => HandlerStack::create(new MockHandler([$response]))]),
            new HttpFactory(),
        );
    }

    public function test_it_lists_installations(): void
    {
        $installations = $this->client(new Response(200, [], json_encode([
            ['id' => 42, 'account' => ['login' => 'acme'], 'target_type' => 'Organization'],
        ])))->installations();

        $this->assertCount(1, $installations);
        $this->assertSame(42, $installations[0]['id']);
    }

    public function test_it_throws_on_a_rejected_app_call(): void
    {
        $this->expectException(TokenExchangeException::class);

        $this->client(new Response(401, [], 'Bad credentials'))->app();
    }
}
