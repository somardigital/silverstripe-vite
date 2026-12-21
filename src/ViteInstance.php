<?php

namespace Somar\Vite;

use SilverStripe\Control\Director;
use SilverStripe\View\HTML;
use SilverStripe\View\Requirements;

/**
 * Per-instance Vite integration.
 */
class ViteInstance
{
    public function __construct(
        private string $name,
        private ViteRegistry $registry,
        private ManifestProvider $manifestProvider,
        private ResourceURLGenerator $resourceURLGenerator,
        private string $devServerUrl,
        private string $devServerCheckUrl,
    ) {
        $this->devServerUrl = rtrim($this->devServerUrl, '/');
        $this->devServerCheckUrl = rtrim($this->devServerCheckUrl, '/');
    }

    /**
     * Whether the Vite dev server config has been initialized.
     */
    private bool $devServerInit = false;

    /**
     * Whether the React refresh runtime has been initialized.
     */
    private bool $reactRefreshRuntimeInit = false;

    /**
     * Whether the Vite dev server is running.
     */
    private ?bool $isDevServerRunning = null;

    /**
     * Paths to disable nonce for (to prevent files being loaded multiple times).
     *
     * @var array<string,string>
     */
    private array $disabledNonceFiles = [];

    public function getName(): string
    {
        return $this->name;
    }

    public function getManifestProvider(): ManifestProvider
    {
        return $this->manifestProvider;
    }

    public function getDevServerUrl(): string
    {
        return $this->devServerUrl;
    }

    public function getDevServerCheckUrl(): string
    {
        return $this->devServerCheckUrl ?: $this->getDevServerUrl();
    }

    public function configDevServer(bool $isReact = false): void
    {
        $this->initDevServer();

        if ($isReact) {
            $this->insertReactRefresh();
        }
    }

    public function javascript(string $file, array $options = []): void
    {
        if ($this->isDevServerRunning()) {
            Requirements::javascript($this->devServerResourceUrl($file), [
                'type' => 'module',
                ...$options,
            ]);
            return;
        }

        $preload = $options['preload'] ?? true;

        $preloads = [];
        $this->addJsFromManifest($file, $options, $preloads);

        if ($preload) {
            $this->insertPreloadTags($preloads);
        }
    }

    public function css(string $file, ?string $media = null, array $options = []): void
    {
        if ($this->isDevServerRunning()) {
            Requirements::css($this->devServerResourceUrl($file), $media, $options);
            return;
        }

        $preload = $options['preload'] ?? true;

        $preloads = [];
        $this->addCssFromManifest($file, $media, $options, $preloads);

        if ($preload) {
            $this->insertPreloadTags($preloads);
        }
    }

    public function preload(string $file, ?string $as = null, ?string $type = null): void
    {
        // Don't do anything if dev server is running, this is only for production
        if ($this->isDevServerRunning()) {
            return;
        }

        $preloads = [];

        if ($as === null) {
            $resolvedPath = $this->manifestProvider->resolvePath($file);
            $as = $this->inferPreloadAs($resolvedPath ?: $file);
        }

        $this->preloadFileFromManifest($file, $as, $type, $preloads);
        $this->insertPreloadTags($preloads);
    }

    public function resourcePath(string $resource): ?string
    {
        return $this->manifestProvider->resolvePath($resource);
    }

    public function resourceURL(string $resource): ?string
    {
        return $this->manifestProvider->resolveURL($resource);
    }

    public function isDevServerRunning(bool $force = false): bool
    {
        if ($this->isDevServerRunning !== null && !$force) {
            return $this->isDevServerRunning;
        }

        $this->isDevServerRunning = false;

        // Never run in live mode
        if (Director::isLive()) {
            return false;
        }

        $devServerCheckUrl = $this->getDevServerCheckUrl();
        if (!$devServerCheckUrl) {
            return false;
        }

        $ch = curl_init($devServerCheckUrl);
        if ($ch === false) {
            return false;
        }

        curl_setopt($ch, CURLOPT_NOBODY, true); // HEAD request only
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

        curl_exec($ch);

        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if (curl_errno($ch) === 0 && $httpCode >= 200 && $httpCode < 500) {
            $this->isDevServerRunning = true;
        }

        return $this->isDevServerRunning;
    }

    public function devServerResourceUrl(string $file): string
    {
        $this->initDevServer();
        return "{$this->devServerUrl}/{$file}";
    }

    public function isDisabledNonceFile(string $file): bool
    {
        return isset($this->disabledNonceFiles[$file]);
    }

    public function isDisabledNoncePath(string $path): bool
    {
        return in_array($path, $this->disabledNonceFiles, true);
    }

    public function addDisabledNonceFile(string $file, string $path): void
    {
        $this->disabledNonceFiles[$file] = $path;
        $this->resourceURLGenerator->addDisabledNoncePath($path);
    }

    public function removeDisabledNonceFile(string $file): void
    {
        $path = $this->disabledNonceFiles[$file] ?? null;
        unset($this->disabledNonceFiles[$file]);

        if ($path) {
            $this->resourceURLGenerator->removeDisabledNoncePath($path);
        }
    }

    protected function inferPreloadAs(string $path): string
    {
        $lower = strtolower($path);

        if (preg_match('/\.(js|cjs|mjs)$/', $lower) === 1) {
            return 'script';
        }

        if (preg_match('/\.(css)$/', $lower) === 1) {
            return 'style';
        }

        if (preg_match('/\.(woff2?|ttf|otf)$/', $lower) === 1) {
            return 'font';
        }

        if (preg_match('/\.(png|jpe?g|gif|webp|svg)$/', $lower) === 1) {
            return 'image';
        }

        return 'script';
    }

    /**
     * Called by ViteRegistry.
     */
    public function insertViteDevClient(): void
    {
        Requirements::javascript($this->devServerResourceUrl('@vite/client'), [
            'type' => 'module',
        ]);
    }

    /**
     * Insert the React refresh preamble for this instance.
     *
     * Each dev server has its own copy of the refresh runtime, so every instance
     * serving React needs its own preamble, whatever the dev_client_mode is.
     */
    public function insertReactRefresh(): void
    {
        if (!$this->isDevServerRunning()) {
            return;
        }

        if ($this->reactRefreshRuntimeInit) {
            return;
        }

        Requirements::insertHeadTags(sprintf(
            '<script type="module">
                import RefreshRuntime from "%s"
                RefreshRuntime.injectIntoGlobalHook(window)
                window.$RefreshReg$ = () => {}
                window.$RefreshSig$ = () => (type) => type
                window.__vite_plugin_react_preamble_installed__ = true
            </script>',
            $this->devServerResourceUrl('@react-refresh')
        ));

        $this->reactRefreshRuntimeInit = true;
    }

    protected function initDevServer(): void
    {
        if ($this->devServerInit) {
            return;
        }

        $this->devServerInit = true;

        if (Director::isLive()) {
            return;
        }

        if (!$this->isDevServerRunning()) {
            return;
        }

        $this->registry->maybeInsertDevClient($this);
    }

    protected function addJsFromManifest(string $file, array $options = [], &$preloads = []): void
    {
        // Chunks can import each other, so skip any we have already added
        if (isset($preloads[$file])) {
            return;
        }

        $resource = $this->manifestProvider->resolveResource($file);
        if (!$resource) {
            return;
        }

        $path = $this->manifestProvider->resolvePath($resource);
        if (!$path) {
            return;
        }

        $this->addDisabledNonceFile($file, $path);
        $preloads[$file] = [
            'path' => $path,
            'as' => 'script',
            // Module scripts are always fetched in CORS mode
            'crossorigin' => $options['crossorigin'] ?? 'anonymous',
        ];

        // These only describe the requested file, not the chunks it imports
        $importOptions = array_diff_key($options, ['integrity' => true, 'provides' => true]);

        foreach ($resource['imports'] ?? [] as $import) {
            $this->addJsFromManifest($import, $importOptions, $preloads);
        }

        foreach ($resource['css'] ?? [] as $css) {
            $cssPath = $this->manifestProvider->resolvePath([
                'file' => $css,
            ]);
            if (!$cssPath) {
                continue;
            }

            $this->addDisabledNonceFile($css, $cssPath);
            $preloads[$css] = [
                'path' => $cssPath,
                'as' => 'style',
            ];

            Requirements::css($cssPath);
        }

        Requirements::javascript($path, [
            'type' => 'module',
            ...$options,
        ]);
    }

    protected function addCssFromManifest(
        string $file,
        ?string $media = null,
        array $options = [],
        array &$preloads = [],
    ): void {
        $path = $this->manifestProvider->resolvePath($file);
        if (!$path) {
            return;
        }

        $this->addDisabledNonceFile($file, $path);
        $preloads[$file] = [
            'path' => $path,
            'as' => 'style',
            // Stylesheets are not fetched in CORS mode unless the caller asks
            'crossorigin' => $options['crossorigin'] ?? null,
        ];

        Requirements::css($path, $media, $options);
    }

    protected function preloadFileFromManifest(
        string $file,
        string $as,
        ?string $type = null,
        array &$preloads = [],
    ): void {
        $path = $this->manifestProvider->resolvePath($file);
        if (!$path) {
            return;
        }

        $this->disabledNonceFiles[$file] = $path;
        $this->resourceURLGenerator->addDisabledNoncePath($path);
        $preloads[$file] = [
            'path' => $path,
            'as' => $as,
            'type' => $type,
            // Fonts are always fetched in CORS mode
            'crossorigin' => strtolower($as) === 'font' ? 'anonymous' : null,
        ];
    }

    protected function isJsPath(string $path): bool
    {
        return preg_match('/\.(js|cjs|mjs)$/', $path) === 1;
    }

    protected function insertPreloadTags(array $files): void
    {
        foreach (array_values($files) as $file) {
            if (!isset($file['path'])) {
                continue;
            }

            $fullPath = $this->resourceURLGenerator->urlForResource($file['path']);
            if (empty($fullPath)) {
                continue;
            }

            $rel = $this->isJsPath($file['path']) ? 'modulepreload' : 'preload';
            unset($file['path']);

            // $file carries as/type/crossorigin, set where the real tag is
            // added, because a preload is only reused if its CORS mode matches
            $tag = HTML::createTag('link', [
                ...$file,
                'rel' => $rel,
                'href' => $fullPath,
            ]);

            Requirements::insertHeadTags($tag);
        }
    }
}
