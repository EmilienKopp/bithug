<?php

declare(strict_types=1);

namespace Bithug\Manifest;

use Bithug\Exceptions\TokenExchangeException;
use RuntimeException;

/**
 * Runs the whole manifest flow from a CLI with no running web app: spin a
 * throwaway local HTTP listener, serve a self-submitting form that posts the
 * manifest to GitHub, then capture the ?code GitHub redirects back and convert
 * it to credentials. The listener dies the moment the code lands.
 *
 * The listen host/port/path are taken from the manifest's redirectUrl, so the
 * callback GitHub was told about always matches what we bind.
 */
final class LocalManifestFlow
{
    public function __construct(
        private readonly ManifestConverter $converter,
    ) {
    }

    /**
     * @param  (callable(string): void)|null  $announce  receives the local URL to open in a browser
     */
    public function run(
        Manifest $manifest,
        ?string $org = null,
        ?string $state = null,
        ?callable $announce = null,
        int $timeout = 300,
    ): AppCredentials {
        $parts = parse_url($manifest->redirectUrl);
        $host = $parts['host'] ?? '127.0.0.1';
        $port = $parts['port'] ?? 80;
        $callbackPath = $parts['path'] ?? '/callback';

        $server = @stream_socket_server("tcp://{$host}:{$port}", $errno, $errstr);

        if ($server === false) {
            throw new RuntimeException(sprintf(
                'Could not bind the local listener on %s:%d (%s). Pick a free port in the redirect url.',
                $host,
                $port,
                $errstr,
            ));
        }

        $startUrl = sprintf('http://%s:%d/', $host, $port);
        $announce ? $announce($startUrl) : fwrite(STDOUT, "Open {$startUrl} to create your app.\n");

        try {
            $code = $this->listen($server, $manifest, $org, $state, $callbackPath, $timeout);
        } finally {
            fclose($server);
        }

        if ($code === null) {
            throw new TokenExchangeException('Timed out waiting for GitHub to redirect back with a code.');
        }

        return $this->converter->convert($code);
    }

    /**
     * @param  resource  $server
     */
    private function listen($server, Manifest $manifest, ?string $org, ?string $state, string $callbackPath, int $timeout): ?string
    {
        $deadline = time() + $timeout;

        while (time() < $deadline) {
            $conn = @stream_socket_accept($server, 5);

            if ($conn === false) {
                continue;
            }

            $request = fread($conn, 8192);
            $target = self::parseRequestTarget(is_string($request) ? $request : '');

            if ($target['path'] === $callbackPath && isset($target['query']['code'])) {
                $this->respond($conn, 200, 'App created. You can close this tab and return to your terminal.');
                fclose($conn);

                return $target['query']['code'];
            }

            if ($target['path'] === '/') {
                $this->respond($conn, 200, $manifest->toHtmlForm($org, $state), 'text/html');
            } else {
                $this->respond($conn, 404, 'Not found.');
            }

            fclose($conn);
        }

        return null;
    }

    /**
     * @return array{method: string, path: string, query: array<string, string>}
     */
    public static function parseRequestTarget(string $request): array
    {
        $line = strtok($request, "\r\n") ?: '';
        $parts = explode(' ', $line);
        $method = $parts[0] ?? '';
        $uri = $parts[1] ?? '/';

        $path = parse_url($uri, PHP_URL_PATH) ?: '/';
        $query = [];
        parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);

        /** @var array<string, string> $query */
        return ['method' => $method, 'path' => $path, 'query' => $query];
    }

    /**
     * @param  resource  $conn
     */
    private function respond($conn, int $status, string $body, string $contentType = 'text/plain'): void
    {
        $reason = $status === 200 ? 'OK' : 'Not Found';

        $response = sprintf(
            "HTTP/1.1 %d %s\r\nContent-Type: %s; charset=utf-8\r\nContent-Length: %d\r\nConnection: close\r\n\r\n%s",
            $status,
            $reason,
            $contentType,
            strlen($body),
            $body,
        );

        fwrite($conn, $response);
    }
}
