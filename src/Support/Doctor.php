<?php

declare(strict_types=1);

namespace Bithug\Support;

use Bithug\Api\AppClient;
use Bithug\Auth\AppJwtFactory;
use Bithug\Auth\InstallationTokenProvider;
use Bithug\Cache\InMemoryCache;
use Bithug\Config;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\SimpleCache\CacheInterface;
use Throwable;

/**
 * Verifies that the configured app id, private key, and installation actually
 * line up and that the token exchange works, walking the same path a real call
 * would. Each step depends on the one before, so a failure stops the walk.
 */
final class Doctor
{
    public function __construct(
        private readonly Config $config,
        private readonly ?CacheInterface $cache = null,
        private readonly ?ClientInterface $http = null,
        private readonly ?RequestFactoryInterface $requestFactory = null,
    ) {
    }

    /**
     * @return list<Check>
     */
    public function run(): array
    {
        $checks = [];

        if (empty($this->config->appId) || empty($this->config->privateKey)) {
            $checks[] = new Check('App credentials', false, 'BITHUG_APP_ID or BITHUG_PRIVATE_KEY is missing.');

            return $checks;
        }
        $checks[] = new Check('App credentials', true, 'app id and private key are set.');

        $jwt = new AppJwtFactory($this->config->appId, $this->config->privateKey);
        $appClient = new AppClient($jwt, $this->config->apiUrl, $this->http, $this->requestFactory);

        try {
            $app = $appClient->app();
        } catch (Throwable $e) {
            $checks[] = new Check('App authentication', false, $e->getMessage());

            return $checks;
        }
        $checks[] = new Check('App authentication', true, 'authenticated as '.($app['slug'] ?? $app['name'] ?? '?').'.');

        if (empty($this->config->installationId)) {
            $checks[] = new Check('Installation configured', false, 'BITHUG_INSTALLATION_ID is missing. Run bithug:install.');

            return $checks;
        }
        $checks[] = new Check('Installation configured', true, 'installation id is set.');

        try {
            $match = $this->findInstallation($appClient);
        } catch (Throwable $e) {
            $checks[] = new Check('Installation found', false, $e->getMessage());

            return $checks;
        }

        if ($match === null) {
            $checks[] = new Check('Installation found', false, 'this app is not installed under installation '.$this->config->installationId.'.');

            return $checks;
        }
        $account = $match['account']['login'] ?? '?';
        $checks[] = new Check('Installation found', true, 'installed on '.$account.'.');

        $provider = new InstallationTokenProvider(
            jwt: $jwt,
            cache: $this->cache ?? new InMemoryCache(),
            installationId: $this->config->installationId,
            apiUrl: $this->config->apiUrl,
            cachePrefix: $this->config->cachePrefix,
            leeway: $this->config->leeway,
            http: $this->http,
            requestFactory: $this->requestFactory,
        );

        try {
            $token = $provider->token();
        } catch (Throwable $e) {
            $checks[] = new Check('Token exchange', false, $e->getMessage());

            return $checks;
        }
        $checks[] = new Check('Token exchange', (bool) $token, $token ? 'minted an installation token.' : 'no token returned.');

        return $checks;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findInstallation(AppClient $appClient): ?array
    {
        foreach ($appClient->installations() as $installation) {
            if ((string) ($installation['id'] ?? '') === (string) $this->config->installationId) {
                return $installation;
            }
        }

        return null;
    }
}
