<?php

namespace Somar\Vite;

use InvalidArgumentException;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Environment;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\Core\Injector\Injector;

/**
 * Creates and caches named Vite instances.
 *
 * This enables multiple Vite builds/dev servers (e.g. multiple themes) to be
 * used within the same Silverstripe request.
 */
class ViteRegistry
{
    use Configurable;
    use Injectable;

    /**
     * Default instance name used when none is specified.
     */
    private static string $default = 'default';

    /**
     * Map of instance configurations.
     *
     * Example:
     *  instances:
     *    app:
     *      build_path: 'themes/app/dist'
     *      manifest_path: '.vite/manifest.json'
     *      dev_server_url_env: 'VITE_APP_SERVER_URL'
     *      dev_server_check_url_env: 'VITE_APP_SERVER_CHECK_URL'
     */
    private static array $instances = [];

    /**
     * Dev client injection mode:
     * - one: Inject @vite/client once (first active instance wins)
     * - all: Inject @vite/client per instance
     */
    private static string $dev_client_mode = 'one';

    /**
     * Cached instances for this request.
     *
     * @var array<string,ViteInstance>
     */
    private array $cache = [];

    /**
     * Tracks which instances have injected @vite/client.
     *
     * @var array<string,bool>
     */
    private static array $devClientInjected = [];

    /**
     * The instance that owns the single injected dev client (dev_client_mode=one).
     */
    private static ?string $devClientOwner = null;

    /**
     * Reset per-request static state.
     *
     * Primarily intended for tests.
     */
    public static function reset(): void
    {
        ViteRegistry::$devClientInjected = [];
        ViteRegistry::$devClientOwner = null;
    }

    public function getDefaultName(): string
    {
        $default = (string) $this->config()->get('default');
        return $default ?: 'default';
    }

    public function getDefault(): ViteInstance
    {
        return $this->get($this->getDefaultName());
    }

    public function get(?string $name = null): ViteInstance
    {
        $name = $name ?: $this->getDefaultName();

        if (isset($this->cache[$name])) {
            return $this->cache[$name];
        }

        $instanceConfig = $this->getInstanceConfig($name);

        /** @var ManifestProvider $manifestProvider */
        $manifestProvider = Injector::inst()->create(ManifestProvider::class);

        if (isset($instanceConfig['build_path'])) {
            $manifestProvider->setBuildPath($instanceConfig['build_path']);
        }

        if (isset($instanceConfig['manifest_path'])) {
            $manifestProvider->setManifestPath($instanceConfig['manifest_path']);
        }

        /** @var ResourceURLGenerator $resourceURLGenerator */
        $resourceURLGenerator = Injector::inst()->get(ResourceURLGenerator::class);

        $devServerUrl = $this->resolveInstanceDevServerUrl($instanceConfig);
        $devServerCheckUrl = $this->resolveInstanceDevServerCheckUrl($instanceConfig, $devServerUrl);

        $instance = new ViteInstance(
            name: $name,
            registry: $this,
            manifestProvider: $manifestProvider,
            resourceURLGenerator: $resourceURLGenerator,
            devServerUrl: $devServerUrl,
            devServerCheckUrl: $devServerCheckUrl,
        );

        $this->cache[$name] = $instance;
        return $instance;
    }

    /**
     * Insert the Vite dev client if appropriate for this instance.
     */
    public function maybeInsertDevClient(ViteInstance $instance): void
    {
        $mode = (string) $this->config()->get('dev_client_mode');

        if ($mode === 'all') {
            if (!empty(ViteRegistry::$devClientInjected[$instance->getName()])) {
                return;
            }

            $instance->insertViteDevClient();
            ViteRegistry::$devClientInjected[$instance->getName()] = true;
            return;
        }

        // Default: 'one'
        if (ViteRegistry::$devClientOwner !== null) {
            return;
        }

        $instance->insertViteDevClient();
        ViteRegistry::$devClientOwner = $instance->getName();
        ViteRegistry::$devClientInjected[$instance->getName()] = true;
    }

    /**
     * Resolve instance config, with a backwards-compatible default instance.
     */
    private function getInstanceConfig(string $name): array
    {
        $instances = (array) $this->config()->get('instances');

        if (isset($instances[$name])) {
            return (array) $instances[$name];
        }

        // Backwards compatible default behaviour: allow the default instance to
        // be created without explicit registry config.
        if ($name === $this->getDefaultName()) {
            return [];
        }

        throw new InvalidArgumentException(sprintf('Vite instance "%s" is not configured', $name));
    }

    private function resolveInstanceDevServerUrl(array $instanceConfig): string
    {
        if (!empty($instanceConfig['dev_server_url'])) {
            return rtrim((string) $instanceConfig['dev_server_url'], '/');
        }

        $envName = (string) ($instanceConfig['dev_server_url_env'] ?? 'VITE_SERVER_URL');

        $envValue = Environment::getEnv($envName);
        if (!$envValue && $envName === 'VITE_SERVER_URL') {
            $envValue = Environment::getEnv('VITE_DEV_SERVER_URL');
        }

        return $envValue ? rtrim((string) $envValue, '/') : '';
    }

    private function resolveInstanceDevServerCheckUrl(array $instanceConfig, string $devServerUrl): string
    {
        if (!empty($instanceConfig['dev_server_check_url'])) {
            return rtrim((string) $instanceConfig['dev_server_check_url'], '/');
        }

        // The global check URL belongs to the global dev server, so don't use it
        // for an instance that has its own
        $usesGlobalServer = empty($instanceConfig['dev_server_url'])
            && ($instanceConfig['dev_server_url_env'] ?? 'VITE_SERVER_URL') === 'VITE_SERVER_URL';

        if (empty($instanceConfig['dev_server_check_url_env']) && !$usesGlobalServer) {
            return $devServerUrl;
        }

        $envName = (string) ($instanceConfig['dev_server_check_url_env'] ?? 'VITE_SERVER_CHECK_URL');

        $envValue = Environment::getEnv($envName);
        if (!$envValue && $envName === 'VITE_SERVER_CHECK_URL') {
            $envValue = Environment::getEnv('VITE_DEV_SERVER_CHECK_URL');
        }

        if ($envValue) {
            return rtrim((string) $envValue, '/');
        }

        return $devServerUrl;
    }
}
