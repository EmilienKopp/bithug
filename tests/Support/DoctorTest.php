<?php

declare(strict_types=1);

namespace Bithug\Tests\Support;

use Bithug\Cache\InMemoryCache;
use Bithug\Config;
use Bithug\Support\Check;
use Bithug\Support\Doctor;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

class DoctorTest extends TestCase
{
    private string $pem;

    protected function setUp(): void
    {
        openssl_pkey_export(openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]), $pem);
        $this->pem = $pem;
    }

    private function doctor(array $responses, int|string|null $installationId): Doctor
    {
        return new Doctor(
            new Config(appId: '1', privateKey: $this->pem, installationId: $installationId),
            new InMemoryCache(),
            new Client(['handler' => HandlerStack::create(new MockHandler($responses))]),
            new HttpFactory(),
        );
    }

    public function test_every_check_passes_when_the_chain_lines_up(): void
    {
        $expiresAt = gmdate('Y-m-d\TH:i:s\Z', time() + 3600);

        $checks = $this->doctor([
            new Response(200, [], json_encode(['slug' => 'my-app'])),
            new Response(200, [], json_encode([['id' => 42, 'account' => ['login' => 'acme']]])),
            new Response(201, [], json_encode(['token' => 'ghs_x', 'expires_at' => $expiresAt])),
        ], 42)->run();

        $this->assertCount(5, $checks);
        $this->assertTrue($this->allOk($checks));
    }

    public function test_it_stops_at_the_installation_when_it_is_not_found(): void
    {
        $checks = $this->doctor([
            new Response(200, [], json_encode(['slug' => 'my-app'])),
            new Response(200, [], json_encode([['id' => 7, 'account' => ['login' => 'other']]])),
        ], 42)->run();

        $this->assertSame('Installation found', end($checks)->name);
        $this->assertFalse($this->allOk($checks));
    }

    public function test_it_stops_at_app_auth_on_bad_credentials(): void
    {
        $checks = $this->doctor([
            new Response(401, [], 'Bad credentials'),
        ], 42)->run();

        $this->assertSame('App authentication', end($checks)->name);
        $this->assertFalse(end($checks)->ok);
    }

    /**
     * @param  list<Check>  $checks
     */
    private function allOk(array $checks): bool
    {
        foreach ($checks as $check) {
            if (! $check->ok) {
                return false;
            }
        }

        return true;
    }
}
