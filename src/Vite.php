<?php

namespace Somar\Vite;

use SilverStripe\Core\Injector\Injectable;

/**
 * Class for requiring app files from a Vite manifest
 *
 * {@link https://vitejs.dev/guide/backend-integration.html}
 */
class Vite implements RequirementsInterface
{
    use Injectable;

    private static $dependencies = [
        'viteRegistry' => '%$' . ViteRegistry::class,
    ];

    public ViteRegistry $viteRegistry;

    /**
     * Manually initialise the Vite dev server. This is useful for when you want
     * to insert the React refresh runtime script.
     */
    public static function configDevServer(bool $isReact = false): void
    {
        Vite::singleton()->getDefaultInstance()->configDevServer($isReact);
    }

    /**
     * Get a named Vite instance.
     */
    public static function for(?string $name = null): ViteInstance
    {
        return static::singleton()->getInstance($name);
    }

    /**
     * Register the given JavaScript file as required.
     *
     * This will also recursively load any imports/css from the chunk as per vite
     * manifest specs
     *
     * @param string $file The javascript file to load, relative to site root
     * @param array $options List of options. Available options include:
     * - 'preload' : Preload the resource (defaults to true)
     * - 'provides' : List of scripts files included in this file
     * - 'async' : Boolean value to set async attribute to script tag
     * - 'defer' : Boolean value to set defer attribute to script tag
     * - 'type' : Override script type= value.
     * - 'integrity' : SubResource Integrity hash
     * - 'crossorigin' : Cross-origin policy for the resource
     */
    public static function javascript(string $file, array $options = []): void
    {
        Vite::singleton()->getDefaultInstance()->javascript($file, $options);
    }

    public static function javascriptFor(string $instance, string $file, array $options = []): void
    {
        Vite::singleton()->getInstance($instance)->javascript($file, $options);
    }

    /**
     * Register the given stylesheet into the list of requirements.
     *
     * @param string $file The CSS file to load, relative to site root
     * @param ?string $media Comma-separated list of media types to use in the link tag
     *                      (e.g. 'screen,projector')
     * @param array $options List of options. Available options include:
     * - 'preload' : Preload the resource (defaults to true)
     * - 'integrity' : SubResource Integrity hash
     * - 'crossorigin' : Cross-origin policy for the resource
     */
    public static function css(string $file, ?string $media = null, array $options = []): void
    {
        Vite::singleton()->getDefaultInstance()->css($file, $media, $options);
    }

    public static function cssFor(string $instance, string $file, ?string $media = null, array $options = []): void
    {
        Vite::singleton()->getInstance($instance)->css($file, $media, $options);
    }

    /**
     * Preload the given file into the head of the document.
     *
     * @param string $file The file to preload, relative to site root
     * @param ?string $as The type of resource to preload
     *                   (e.g. 'script', 'style', 'font', 'image', 'document')
     * @param ?string $type The MIME type of the resource
     */
    public static function preload(string $file, ?string $as = null, ?string $type = null): void
    {
        Vite::singleton()->getDefaultInstance()->preload($file, $as, $type);
    }

    public static function preloadFor(string $instance, string $file, ?string $as = null, ?string $type = null): void
    {
        Vite::singleton()->getInstance($instance)->preload($file, $as, $type);
    }

    /**
     * Resolve resource path from the manifest
     */
    public static function resourcePath(string $resource): ?string
    {
        return static::singleton()->getDefaultInstance()->resourcePath($resource);
    }

    public static function resourcePathFor(string $instance, string $resource): ?string
    {
        return static::singleton()->getInstance($instance)->resourcePath($resource);
    }

    /**
     * Resolve resource URL from the manifest
     */
    public static function resourceURL(string $resource): ?string
    {
        return static::singleton()->getDefaultInstance()->resourceURL($resource);
    }

    public static function resourceURLFor(string $instance, string $resource): ?string
    {
        return static::singleton()->getInstance($instance)->resourceURL($resource);
    }

    /**
     * Register a JavaScript file with the default instance.
     *
     * @see Vite::javascript()
     */
    public function requireJavascript(string $file, array $options = []): void
    {
        $this->getDefaultInstance()->javascript($file, $options);
    }

    /**
     * Register a stylesheet with the default instance.
     *
     * @see Vite::css()
     */
    public function requireCss(string $file, ?string $media = null, array $options = []): void
    {
        $this->getDefaultInstance()->css($file, $media, $options);
    }

    /**
     * Preload a file with the default instance.
     *
     * @see Vite::preload()
     */
    public function requirePreload(string $file, ?string $as = null, ?string $type = null): void
    {
        $this->getDefaultInstance()->preload($file, $as, $type);
    }

    /**
     * Insert the React refresh runtime script for the default instance
     */
    public function insertReactRefresh(): void
    {
        $this->getDefaultInstance()->insertReactRefresh();
    }

    /**
     * Check whether the default instance's Vite dev server is actually running
     */
    public function isDevServerRunning(bool $force = false): bool
    {
        return $this->getDefaultInstance()->isDevServerRunning($force);
    }

    /**
     * URL to the default instance's Vite HMR dev server
     */
    public function getDevServerUrl(): string
    {
        return $this->getDefaultInstance()->getDevServerUrl();
    }

    /**
     * URL used to check if the default instance's dev server is running
     */
    public function getDevServerCheckUrl(): string
    {
        return $this->getDefaultInstance()->getDevServerCheckUrl();
    }

    /**
     * Get the URL for a resource from the default instance's dev server
     */
    public function devServerResourceUrl(string $file): string
    {
        return $this->getDefaultInstance()->devServerResourceUrl($file);
    }

    /**
     * Get the default instance's manifest provider
     */
    public function getManifestProvider(): ManifestProvider
    {
        return $this->getDefaultInstance()->getManifestProvider();
    }

    public function isDisabledNonceFile(string $file): bool
    {
        return $this->getDefaultInstance()->isDisabledNonceFile($file);
    }

    public function isDisabledNoncePath(string $path): bool
    {
        return $this->getDefaultInstance()->isDisabledNoncePath($path);
    }

    public function addDisabledNonceFile(string $file, string $path): void
    {
        $this->getDefaultInstance()->addDisabledNonceFile($file, $path);
    }

    public function removeDisabledNonceFile(string $file): void
    {
        $this->getDefaultInstance()->removeDisabledNonceFile($file);
    }

    private function getInstance(?string $name = null): ViteInstance
    {
        return $this->viteRegistry->get($name);
    }

    private function getDefaultInstance(): ViteInstance
    {
        return $this->viteRegistry->getDefault();
    }
}
