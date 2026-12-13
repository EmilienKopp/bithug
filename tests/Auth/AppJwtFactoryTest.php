<?php

declare(strict_types=1);

namespace Bithug\Tests\Auth;

use Bithug\Auth\AppJwtFactory;
use Bithug\Exceptions\MissingCredentialsException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use PHPUnit\Framework\TestCase;

class AppJwtFactoryTest extends TestCase
{
    private string $privateKey;

    private string $publicKey;

    protected function setUp(): void
    {
        $resource = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);

        openssl_pkey_export($resource, $pem);
        $this->privateKey = $pem;
        $this->publicKey = openssl_pkey_get_details($resource)['key'];
    }

    public function test_it_signs_a_verifiable_app_jwt(): void
    {
        $now = time();

        $jwt = (new AppJwtFactory('12345', $this->privateKey))->make($now);

        $decoded = JWT::decode($jwt, new Key($this->publicKey, 'RS256'));

        $this->assertSame('12345', $decoded->iss);
        $this->assertSame($now - 60, $decoded->iat);
        $this->assertSame($now + 540, $decoded->exp);
        $this->assertLessThanOrEqual(600, $decoded->exp - $decoded->iat - 60);
    }

    public function test_it_decodes_a_pem_with_escaped_newlines(): void
    {
        $escaped = str_replace("\n", '\n', $this->privateKey);

        $jwt = (new AppJwtFactory('12345', $escaped))->make(time());

        $decoded = JWT::decode($jwt, new Key($this->publicKey, 'RS256'));
        $this->assertSame('12345', $decoded->iss);
    }

    public function test_it_throws_without_credentials(): void
    {
        $this->expectException(MissingCredentialsException::class);

        (new AppJwtFactory(null, null))->make(1_700_000_000);
    }
}
