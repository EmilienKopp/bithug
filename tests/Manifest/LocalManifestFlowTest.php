<?php

declare(strict_types=1);

namespace Bithug\Tests\Manifest;

use Bithug\Manifest\LocalManifestFlow;
use PHPUnit\Framework\TestCase;

class LocalManifestFlowTest extends TestCase
{
    public function test_it_parses_the_callback_code_off_the_request_line(): void
    {
        $request = "GET /callback?code=abc123&state=s1 HTTP/1.1\r\nHost: 127.0.0.1:8099\r\n\r\n";

        $target = LocalManifestFlow::parseRequestTarget($request);

        $this->assertSame('GET', $target['method']);
        $this->assertSame('/callback', $target['path']);
        $this->assertSame('abc123', $target['query']['code']);
        $this->assertSame('s1', $target['query']['state']);
    }

    public function test_it_parses_the_root_request_with_no_query(): void
    {
        $target = LocalManifestFlow::parseRequestTarget("GET / HTTP/1.1\r\n\r\n");

        $this->assertSame('/', $target['path']);
        $this->assertSame([], $target['query']);
    }

    public function test_it_tolerates_a_blank_request(): void
    {
        $target = LocalManifestFlow::parseRequestTarget('');

        $this->assertSame('/', $target['path']);
        $this->assertSame([], $target['query']);
    }
}
