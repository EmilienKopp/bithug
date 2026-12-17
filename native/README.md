# bithug-discussions (native binary)

An AOT-compilable build of the `bithug discussions` command, compiled to a
standalone binary with [elephc](https://elephc.dev).

## What compiles, and what doesn't

elephc compiles a static subset of PHP. Tested against this project:

- **Multi-file + namespaced classes: yes.** elephc follows `require` with
  compile-time-constant paths and resolves classes/functions across files. This
  binary is *not* one big file.
- **The pure package classes compile unchanged.** `Reply`, `Comment`,
  `Discussion`, `MarkdownRenderer`, `Mirror` are `require`d straight from
  `../src/Discussions/` and reused verbatim. The binary's mirror output is
  byte-identical to the Composer command's.
- **Composer's autoloader does not compile.** `vendor/composer/ClassLoader.php`
  does `include $file` on a runtime variable; elephc only allows
  compile-time-constant include paths. So this bootstrap `require`s each class
  explicitly instead of `vendor/autoload.php`.
- **soloterm/screen does not compile.** elephc's type checker is stricter than
  soloterm's code (untyped `offsetGet`, variables retyped across array shapes,
  `array_replace` typing). So the TUI composes frames with a small
  `TextScreen` (mb_* width math) instead. The Composer package keeps real
  soloterm.
- **PSR-18 / php-http discovery does not compile** (runtime class scanning), so
  the transport is curl.

## Files

| File | Role |
| --- | --- |
| `discussions.php` | Entry point: static `require`s + arg parsing + `run()`. |
| `../src/Discussions/*` | Reused package classes (DTOs, renderer, mirror). |
| `src/Token.php` | Token lookup: env, then `~/.config/gh/hosts.yml`. |
| `src/Fetch.php` | curl GraphQL client, parses into the package `Discussion`. |
| `src/TextScreen.php` | soloterm substitute: width/height frame clamping. |
| `src/Browser.php` | TUI (stty raw mode) reusing `MarkdownRenderer` + `Mirror`. |

## Build

Requires elephc (`curl -fsSL https://get.elephc.dev | sh`, then
`elvm install latest && elvm use latest --global`).

```bash
cd native
elephc native add curl     # one-time: pins static libcurl + openssl into elephc.lock
elephc native add pcre2    # one-time: preg_*
elephc build --target linux-x86_64 discussions.php -o bithug-discussions
```

Targets: `linux-x86_64`, `linux-aarch64`, `macos-aarch64`, `macos-x86_64`,
`windows-x86_64`. `elephc native install` restocks the pinned packages from
cache on a fresh machine.

## Run

```bash
./bithug-discussions owner/repo [owner/repo...]        # interactive TUI (needs a TTY)
./bithug-discussions owner/repo --mirror --dir docs/discussions   # batch
```

Keys: `↑/↓` move · `enter` open · `m` mirror one · `a` mirror all · `q` quit.

Auth, in order: `GH_TOKEN`, `BITHUG_TOKEN`, then `~/.config/gh/hosts.yml`.
`BITHUG_API_URL` overrides the endpoint for GHES.

## Keeping it in sync

The domain classes are shared with the package, so they never drift. Only the
four native adapters diverge, and only where elephc forces it (curl vs PSR-18,
TextScreen vs soloterm). Keep their behaviour aligned with the package's
`DiscussionsClient`, `GitHubToken`, and `DiscussionBrowser` by hand.
