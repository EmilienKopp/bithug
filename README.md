# bithug

[![tests](https://github.com/EmilienKopp/bithug/actions/workflows/tests.yml/badge.svg)](https://github.com/EmilienKopp/bithug/actions/workflows/tests.yml)
[![Latest Version](https://img.shields.io/packagist/v/splitstack/bithug.svg)](https://packagist.org/packages/splitstack/bithug)
[![License](https://img.shields.io/packagist/l/splitstack/bithug.svg)](LICENSE)

Painless GitHub **App** integration for PHP. Installation-token auth behind one
clean handle, plus a CLI that automates the GitHub setup you normally click
through by hand.

Wiring a GitHub App into a PHP project usually means hand-signing a short-lived
RS256 JWT, exchanging it for a ~1h installation token, caching and refreshing
that token yourself, and before any of it, a manual slog through GitHub's UI to
create the app and dig the installation id out of a redirect URL. bithug does
all of that for you.

It is framework-agnostic: a small core on PSR interfaces (PSR-18 HTTP, PSR-16
cache), with a standalone CLI. A Laravel bridge is planned.

## Install

```bash
composer require splitstack/bithug
```

bithug talks HTTP through any PSR-18 client. If your project does not already
ship one, add Guzzle (it provides both the client and the PSR-17 factories):

```bash
composer require guzzlehttp/guzzle
```

Requires PHP 8.2+ and the `openssl` extension.

## The token handle

One contract, `token(): ?string`, whether you authenticate as an App
installation or with a personal access token.

```php
use Bithug\Bithug;

$bithug = Bithug::fromArray([
    'auth' => 'installation',
    'app' => [
        'id' => getenv('BITHUG_APP_ID'),
        'private_key' => getenv('BITHUG_PRIVATE_KEY'), // PEM or path; \n escapes are fine
        'installation_id' => getenv('BITHUG_INSTALLATION_ID'),
    ],
]);

$token = $bithug->token(); // minted, cached, and refreshed before expiry
```

Personal access token, for the simple single-user case:

```php
$bithug = Bithug::fromArray(['auth' => 'pat', 'pat' => getenv('BITHUG_TOKEN')]);
$token = $bithug->token();
```

Drop the token into a REST call or bake it into a git-over-HTTPS remote:

```php
$remote = "https://x-access-token:{$token}@github.com/acme/widgets.git";
```

### Bring your own cache and HTTP client

Installation tokens are cached until just before they expire. By default bithug
uses a per-process in-memory cache; pass any PSR-16 cache to persist across
requests (Laravel's cache repository is a PSR-16 cache), and any PSR-18 client
to control the transport:

```php
$bithug = new Bithug($config, $psr16Cache, $psr18Client, $psr17RequestFactory);
```

## CLI

The `bithug` binary reads `BITHUG_*` from the environment and from a `.env` file
in the working directory.

| Command | What it does |
| --- | --- |
| `bithug create-app` | Create a GitHub App via the manifest flow and write its credentials to `.env`. |
| `bithug install` | List the app's installations and their ids. `--write` saves the id to `.env`. |
| `bithug token` | Mint and print a token for the configured auth mode. |
| `bithug doctor` | Verify the app id, key, and installation line up and the token exchange works. |
| `bithug discussions <owner/repo>…` | Browse a repo's GitHub Discussions in an interactive TUI, and mirror them to local markdown. |

### Bootstrapping an app from scratch

`create-app` spins a throwaway local listener, serves a form that posts your
manifest to GitHub, and captures the credentials GitHub redirects back. No
running web app, no copy-pasting keys.

```bash
vendor/bin/bithug create-app \
  --name "My App" \
  --permission contents:write \
  --permission metadata:read \
  --event push \
  --webhook-url https://example.com/webhook
```

It prints a local URL. Open it, confirm the app on GitHub, and bithug writes
`BITHUG_APP_ID`, `BITHUG_PRIVATE_KEY`, and `BITHUG_WEBHOOK_SECRET` to `.env`.

Then install the app on an account and capture the installation id:

```bash
vendor/bin/bithug install --write
```

And check everything lines up:

```bash
vendor/bin/bithug doctor
```

```
✓ App credentials — app id and private key are set.
✓ App authentication — authenticated as my-app.
✓ Installation configured — installation id is set.
✓ Installation found — installed on acme.
✓ Token exchange — minted an installation token.
```

Create the app under an organization with `--org acme`. Point at GitHub
Enterprise Server by setting `BITHUG_API_URL`.

### Mirroring Discussions

Discussions are the one GitHub surface the REST API does not expose, so they are
easy to lose track of. `bithug discussions` reads them over GraphQL and brings
them into your repo as plain markdown.

```bash
bithug discussions acme/widgets acme/docs
```

An interactive browser opens: `↑`/`↓` to move, `enter` to read a discussion
(with its comment thread and replies), `m` to mirror the current one to disk,
`a` to mirror all, `q` to quit. Each mirror writes
`docs/discussions/<repo>/<number>-<slug>.md` with YAML frontmatter.

To mirror everything without the TUI (CI, or no TTY):

```bash
bithug discussions acme/widgets --mirror --dir docs/discussions
```

The browser needs `soloterm/screen` (`composer require soloterm/screen`); without
it, `discussions` falls back to mirroring. Auth reuses the `token()` handle when
`BITHUG_*` is configured, otherwise your logged-in `gh` CLI.

## Configuration

| Variable | Default | Purpose |
| --- | --- | --- |
| `BITHUG_AUTH` | `installation` | `installation` or `pat`. |
| `BITHUG_APP_ID` | | GitHub App id. |
| `BITHUG_PRIVATE_KEY` | | PEM contents (escaped `\n` is fine) or a path to the `.pem`. |
| `BITHUG_INSTALLATION_ID` | | Installation to mint tokens for. |
| `BITHUG_TOKEN` | | Personal access token, when `auth` is `pat`. |
| `BITHUG_API_URL` | `https://api.github.com` | Override for GitHub Enterprise Server. |
| `BITHUG_CACHE_PREFIX` | `bithug` | Cache key prefix. |
| `BITHUG_CACHE_LEEWAY` | `60` | Seconds before expiry to refresh a token. |

The private key never leaves the box. Only the short-lived token goes over the
wire.

## How it works

An App authenticates in two steps. bithug signs a 10-minute RS256 JWT with your
private key to authenticate as the app, exchanges it at
`/app/installations/{id}/access_tokens` for an installation token, and caches
that token until shortly before it expires. `token()` hands back a valid one
every time, minting a fresh token only when the cache is cold.

`create-app` uses GitHub's
[App Manifest flow](https://docs.github.com/apps/sharing-github-apps/registering-a-github-app-from-a-manifest),
which returns the App id, private key, and webhook secret in a single response.

## License

MIT.
