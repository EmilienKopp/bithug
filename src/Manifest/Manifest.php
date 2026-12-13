<?php

declare(strict_types=1);

namespace Bithug\Manifest;

/**
 * The declarative description of a GitHub App: name, permissions, webhook. You
 * hand this to GitHub's manifest flow and it hands back a fully created app, so
 * permissions and webhook config stop being manual clicking.
 *
 * @see https://docs.github.com/apps/sharing-github-apps/registering-a-github-app-from-a-manifest
 */
final class Manifest
{
    /**
     * @param  array<string, string>  $permissions  e.g. ['contents' => 'write', 'metadata' => 'read']
     * @param  list<string>  $events  webhook event names, e.g. ['push', 'pull_request']
     * @param  array<string, mixed>  $extra  any manifest keys not modelled here
     */
    public function __construct(
        public readonly string $name,
        public readonly string $redirectUrl,
        public readonly ?string $url = null,
        public readonly ?string $webhookUrl = null,
        public readonly bool $webhookActive = true,
        public readonly bool $public = false,
        public readonly array $permissions = [],
        public readonly array $events = [],
        public readonly array $extra = [],
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $manifest = [
            'name' => $this->name,
            // GitHub requires a homepage url; the redirect target is a fine default.
            'url' => $this->url ?? $this->redirectUrl,
            'redirect_url' => $this->redirectUrl,
            'public' => $this->public,
        ];

        if ($this->webhookUrl !== null) {
            $manifest['hook_attributes'] = [
                'url' => $this->webhookUrl,
                'active' => $this->webhookActive,
            ];
        }

        if ($this->permissions !== []) {
            $manifest['default_permissions'] = $this->permissions;
        }

        if ($this->events !== []) {
            $manifest['default_events'] = $this->events;
        }

        return array_merge($manifest, $this->extra);
    }

    public function toJson(): string
    {
        return json_encode($this->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    /**
     * The URL GitHub's new-app form must POST to. Pass an org to create the app
     * under an organization; a state string guards against CSRF on the round trip.
     */
    public function formUrl(?string $org = null, ?string $state = null, string $githubUrl = 'https://github.com'): string
    {
        $base = rtrim($githubUrl, '/');

        $path = $org !== null
            ? sprintf('/organizations/%s/settings/apps/new', rawurlencode($org))
            : '/settings/apps/new';

        return $base.$path.($state !== null ? '?state='.rawurlencode($state) : '');
    }

    /**
     * A self-submitting HTML form that posts this manifest to GitHub. The local
     * redirect listener serves this so the browser round-trips without a running app.
     */
    public function toHtmlForm(?string $org = null, ?string $state = null, string $githubUrl = 'https://github.com'): string
    {
        $action = htmlspecialchars($this->formUrl($org, $state, $githubUrl), ENT_QUOTES);
        $manifest = htmlspecialchars($this->toJson(), ENT_QUOTES);

        return <<<HTML
            <!doctype html>
            <html>
            <body onload="document.forms[0].submit()">
            <form action="{$action}" method="post">
            <input type="hidden" name="manifest" value="{$manifest}">
            <noscript><button type="submit">Create GitHub App</button></noscript>
            </form>
            </body>
            </html>
            HTML;
    }
}
