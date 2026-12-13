<?php

declare(strict_types=1);

namespace Bithug\Tests\Support;

use Bithug\Support\EnvFile;
use PHPUnit\Framework\TestCase;

class EnvFileTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        $this->path = tempnam(sys_get_temp_dir(), 'bithug_env_');
    }

    protected function tearDown(): void
    {
        @unlink($this->path);
    }

    public function test_it_appends_new_keys_and_replaces_existing_ones(): void
    {
        file_put_contents($this->path, "APP_NAME=demo\nBITHUG_APP_ID=1\n");

        (new EnvFile($this->path))->upsert([
            'BITHUG_APP_ID' => '42',
            'BITHUG_INSTALLATION_ID' => '99',
        ]);

        $values = (new EnvFile($this->path))->read();
        $this->assertSame('demo', $values['APP_NAME']);
        $this->assertSame('42', $values['BITHUG_APP_ID']);
        $this->assertSame('99', $values['BITHUG_INSTALLATION_ID']);
    }

    public function test_it_round_trips_a_quoted_escaped_pem(): void
    {
        $pem = '-----BEGIN KEY-----\nabc\n-----END KEY-----';

        (new EnvFile($this->path))->upsert(['BITHUG_PRIVATE_KEY' => $pem]);

        $raw = (string) file_get_contents($this->path);
        $this->assertStringContainsString('BITHUG_PRIVATE_KEY="', $raw);
        $this->assertSame($pem, (new EnvFile($this->path))->read()['BITHUG_PRIVATE_KEY']);
    }
}
