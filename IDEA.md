# bithug

A Laravel package that makes GitHub **App** integration painless, so you never
hand-roll JWT minting or click through GitHub's settings UI again.

## The problem

Wiring a GitHub App into a Laravel app today means:

- Hand-signing a short-lived RS256 JWT with the app's private key.
- Exchanging it at `/app/installations/{id}/access_tokens` for a ~1h
  installation token, and caching/refreshing it yourself.
- Threading that token into every REST/git call.
- And _before any of that_, a manual slog through GitHub's UI: create the app,
  set permissions, generate a key, install it, then dig the installation id out
  of a redirect URL (it's shown nowhere as a labeled field).

It's the same boilerplate every project rewrites. GitHub is becoming the hub
devs build everything on, and this is still a papercut each time.

## What bithug gives you

### 1. Auth as a clean handle

A token provider that mints, caches, and refreshes installation tokens behind
one contract — `token(): ?string` — plus a PAT fallback for the simple case.
Drop-in for both REST and git-over-HTTPS (bake the token into the remote url).
Config-driven, env-only. The private key never leaves the box; only the
short-lived token goes over the wire.

### 2. Artisan commands for the GitHub-UI part

The real quality-of-life win: automate the setup that today is manual clicking,
using GitHub's **App Manifest flow** (`POST /app-manifests/{code}/conversions`),
which returns the App ID, private key, and webhook secret in one shot.

- `bithug:create-app` — declare name + permissions + webhook in a manifest,
  open the one-click confirm, capture App ID + private key + webhook secret,
  write them to `.env`. Permissions stop being manual too (they live in the
  manifest).
- `bithug:install` — fetch and print the installation id via `GET
/app/installations` with the app JWT (no more URL spelunking).
- `bithug:token` — mint and print an installation token for debugging.
- `bithug:doctor` — verify app id + key + installation line up and the token
  exchange works.

### 3. (maybe) Webhook glue

Signature-verified webhook route + a dispatch seam, since most App users want
events too. Optional, later.

## Why it could matter

Everyone rebuilds this. A small, well-named package that covers _both_ the auth
plumbing and the setup friction — not just a JWT helper — would save every
Laravel+GitHub-App project the same afternoon. Probot does this for Node; PHP
has no equivalent.

## Prior art to lean on / not duplicate

- `knplabs/github-api` + `GrahamCampbell/Laravel-GitHub` — solid REST + some app auth.
  bithug sits _above_ these (or wraps them) and adds the manifest/CLI setup
  layer they don't have.
- `lcobucci/jwt` / `firebase/php-jwt` — signing.
- Probot (Node) — the manifest-flow UX to emulate.

## Open questions

- Wrap `knplabs/github-api`, or stay dependency-light with a thin client?
- How to run the manifest flow from a CLI with no running web app (spin a
  temporary local listener for the redirect?).
- Multi-installation / org support and token scoping per repo.
