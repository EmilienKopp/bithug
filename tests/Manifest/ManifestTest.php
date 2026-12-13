<?php

declare(strict_types=1);

namespace Bithug\Tests\Manifest;

use Bithug\Manifest\Manifest;
use PHPUnit\Framework\TestCase;

class ManifestTest extends TestCase
{
    public function test_it_builds_the_manifest_payload(): void
    {
        $manifest = new Manifest(
            name: 'My App',
            redirectUrl: 'http://127.0.0.1:8099/callback',
            webhookUrl: 'https://example.com/webhook',
            permissions: ['contents' => 'write'],
            events: ['push'],
        );

        $this->assertSame([
            'name' => 'My App',
            'url' => 'http://127.0.0.1:8099/callback',
            'redirect_url' => 'http://127.0.0.1:8099/callback',
            'public' => false,
            'hook_attributes' => ['url' => 'https://example.com/webhook', 'active' => true],
            'default_permissions' => ['contents' => 'write'],
            'default_events' => ['push'],
        ], $manifest->toArray());
    }

    public function test_it_omits_webhook_and_empty_collections(): void
    {
        $manifest = new Manifest(name: 'Bare', redirectUrl: 'http://127.0.0.1/cb');

        $array = $manifest->toArray();
        $this->assertArrayNotHasKey('hook_attributes', $array);
        $this->assertArrayNotHasKey('default_permissions', $array);
        $this->assertArrayNotHasKey('default_events', $array);
    }

    public function test_form_url_targets_personal_and_org_endpoints(): void
    {
        $manifest = new Manifest(name: 'X', redirectUrl: 'http://127.0.0.1/cb');

        $this->assertSame(
            'https://github.com/settings/apps/new?state=abc',
            $manifest->formUrl(state: 'abc'),
        );
        $this->assertSame(
            'https://github.com/organizations/acme/settings/apps/new',
            $manifest->formUrl(org: 'acme'),
        );
    }

    public function test_html_form_embeds_action_and_manifest(): void
    {
        $manifest = new Manifest(name: 'X', redirectUrl: 'http://127.0.0.1/cb');

        $html = $manifest->toHtmlForm(state: 's1');

        $this->assertStringContainsString('method="post"', $html);
        $this->assertStringContainsString('settings/apps/new?state=s1', $html);
        $this->assertStringContainsString('name="manifest"', $html);
    }
}
