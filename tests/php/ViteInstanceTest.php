<?php

use PHPUnit\Framework\Attributes\DataProvider;
use SilverStripe\Core\Config\Config;
use SilverStripe\Core\Environment;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\View\Requirements;
use SilverStripe\View\Requirements_Backend;
use Somar\Vite\Vite;
use Somar\Vite\ViteInstance;
use Somar\Vite\ViteRegistry;

class ViteInstanceTest extends SapphireTest
{
    private const JS = 'assets/main-CQR3FgWa.js';
    private const VENDOR = 'assets/vendor-Bb_T3VKX.js';
    private const CSS = 'assets/main-CwpJinQU.css';
    private const FONT = 'assets/material-symbols-outlined-DYIxNeWa.woff2';

    private const ENV_NAMES = [
        'VITE_SERVER_URL',
        'VITE_DEV_SERVER_URL',
        'VITE_SERVER_CHECK_URL',
        'VITE_DEV_SERVER_CHECK_URL',
        'VITE_TWO_URL',
    ];

    private array $originalEnv = [];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (self::ENV_NAMES as $name) {
            $this->originalEnv[$name] = Environment::getEnv($name);
            Environment::setEnv($name, '');
        }

        Requirements::set_backend(Requirements_Backend::create());
        ViteRegistry::reset();
        Injector::inst()->unregisterNamedObject(Vite::class);
        Injector::inst()->unregisterNamedObject(ViteRegistry::class);

        Config::modify()->set(ViteRegistry::class, 'default', 'one');
        Config::modify()->set(ViteRegistry::class, 'dev_client_mode', 'one');
        Config::modify()->set(ViteRegistry::class, 'instances', [
            'one' => ['build_path' => 'tests/resources', 'dev_server_url' => 'http://one.test:5173'],
            'two' => ['build_path' => 'tests/resources', 'dev_server_url_env' => 'VITE_TWO_URL'],
        ]);
    }

    protected function tearDown(): void
    {
        foreach ($this->originalEnv as $name => $value) {
            Environment::setEnv($name, $value);
        }

        ViteRegistry::reset();
        parent::tearDown();
    }

    public function testImportedChunksAndCssArePreloaded(): void
    {
        $this->useManifest([
            'main.js' => ['file' => self::JS, 'imports' => ['_vendor.js']],
            '_vendor.js' => ['file' => self::VENDOR, 'css' => [self::CSS]],
        ]);

        Vite::javascript('main.js');

        $this->assertCount(1, $this->tags('link', 'modulepreload', self::JS));
        $this->assertCount(1, $this->tags('link', 'modulepreload', self::VENDOR));
        $this->assertCount(1, $this->tags('link', 'preload', self::CSS));
    }

    public function testCircularImportsAreAddedOnce(): void
    {
        $this->useManifest([
            'main.js' => ['file' => self::JS, 'imports' => ['_vendor.js']],
            '_vendor.js' => ['file' => self::VENDOR, 'imports' => ['main.js']],
        ]);

        Vite::javascript('main.js');

        $this->assertCount(1, $this->tags('script', 'module', self::JS));
        $this->assertCount(1, $this->tags('script', 'module', self::VENDOR));
    }

    public function testIntegrityOnlyAppliesToRequestedFile(): void
    {
        $this->useManifest([
            'main.js' => ['file' => self::JS, 'imports' => ['_vendor.js']],
            '_vendor.js' => ['file' => self::VENDOR],
        ]);

        Vite::javascript('main.js', ['integrity' => 'sha384-main', 'crossorigin' => 'use-credentials']);

        $main = $this->tags('script', 'module', self::JS)[0];
        $vendor = $this->tags('script', 'module', self::VENDOR)[0];

        $this->assertStringContainsString('integrity="sha384-main"', $main);
        $this->assertStringNotContainsString('integrity', $vendor);
        $this->assertStringContainsString('crossorigin="use-credentials"', $vendor);
    }

    public function testPreloadCrossoriginMatchesTheRealRequest(): void
    {
        $this->useManifest([
            'main.js' => ['file' => self::JS, 'css' => [self::CSS]],
            'font.woff2' => ['file' => self::FONT],
        ]);

        Vite::javascript('main.js');
        Vite::preload('font.woff2');

        $script = $this->tags('link', 'modulepreload', self::JS)[0];
        $style = $this->tags('link', 'preload', self::CSS)[0];
        $font = $this->tags('link', 'preload', self::FONT)[0];

        $this->assertStringContainsString('crossorigin="anonymous"', $script);
        $this->assertStringNotContainsString('crossorigin', $style);
        $this->assertStringContainsString('as="font"', $font);
        $this->assertStringContainsString('crossorigin="anonymous"', $font);
    }

    public function testCssPreloadUsesCallerCrossorigin(): void
    {
        $this->useManifest(['main.css' => ['file' => self::CSS]]);

        Vite::css('main.css', null, ['crossorigin' => 'use-credentials']);

        $preload = $this->tags('link', 'preload', self::CSS)[0];
        $this->assertStringContainsString('crossorigin="use-credentials"', $preload);
    }

    public function testResourceURLReturnsNullForUnknownResource(): void
    {
        $this->useManifest(['main.js' => ['file' => self::JS]]);

        $this->assertNull(Vite::resourceURL('unknown.png'));
    }

    public function testReactRefreshIsValidModuleScript(): void
    {
        $this->forceDevServer('one');

        Vite::configDevServer(true);
        Vite::configDevServer(true);

        $html = $this->html();
        $this->assertSame(1, substr_count($html, 'injectIntoGlobalHook'));
        $this->assertStringNotContainsString('\n', $html);
        // Static imports are only valid at the top level of a module
        $this->assertMatchesRegularExpression(
            '#<script type="module">\s*import RefreshRuntime from "http://one\.test:5173/@react-refresh"\s#',
            $html
        );
    }

    #[DataProvider('provideDevClientModes')]
    public function testEachInstanceGetsReactRefresh(string $mode, int $expectedClients): void
    {
        Config::modify()->set(ViteRegistry::class, 'dev_client_mode', $mode);
        Environment::setEnv('VITE_TWO_URL', 'http://two.test:5174');
        $this->forceDevServer('one');
        $this->forceDevServer('two');

        Vite::javascript('main.js');
        Vite::for('two')->configDevServer(true);

        $html = $this->html();
        $this->assertStringContainsString('"http://two.test:5174/@react-refresh"', $html);
        $this->assertSame($expectedClients, substr_count($html, '/@vite/client'));
    }

    public static function provideDevClientModes(): array
    {
        return [
            'one' => ['one', 1],
            'all' => ['all', 2],
        ];
    }

    public function testInstanceWithOwnServerIgnoresGlobalCheckUrl(): void
    {
        Environment::setEnv('VITE_SERVER_CHECK_URL', 'http://global.test:5173');
        Environment::setEnv('VITE_TWO_URL', 'http://two.test:5174');

        $this->assertSame('http://one.test:5173', Vite::for('one')->getDevServerCheckUrl());
        $this->assertSame('http://two.test:5174', Vite::for('two')->getDevServerCheckUrl());
    }

    public function testGlobalEnvStillConfiguresDefaultInstance(): void
    {
        Config::modify()->set(ViteRegistry::class, 'default', 'default');
        Environment::setEnv('VITE_SERVER_URL', 'http://global.test:5173/');
        Environment::setEnv('VITE_SERVER_CHECK_URL', 'http://check.test:5173');

        $this->assertSame('http://global.test:5173', Vite::singleton()->getDevServerUrl());
        $this->assertSame('http://check.test:5173', Vite::singleton()->getDevServerCheckUrl());
    }

    public function testViteKeepsDevServerMethods(): void
    {
        $this->forceDevServer('one');

        $this->assertTrue(Vite::singleton()->isDevServerRunning());
        $this->assertSame('http://one.test:5173/main.js', Vite::singleton()->devServerResourceUrl('main.js'));
    }

    public function testViteKeepsManifestProviderGetter(): void
    {
        $this->assertSame(
            Vite::for('one')->getManifestProvider(),
            Vite::singleton()->getManifestProvider()
        );
    }

    private function useManifest(array $manifest): void
    {
        $property = new ReflectionProperty(ViteInstance::class, 'isDevServerRunning');
        $property->setValue(Vite::for('one'), false);

        Vite::for('one')->getManifestProvider()->setManifest($manifest);
    }

    /**
     * Pretend the dev server is up, so tests don't need a real one
     */
    private function forceDevServer(string $instance): void
    {
        $property = new ReflectionProperty(ViteInstance::class, 'isDevServerRunning');
        $property->setValue(Vite::for($instance), true);
    }

    private function html(): string
    {
        return Requirements::backend()->includeInHTML('<html><head></head><body></body></html>');
    }

    /**
     * Find rendered tags with the given rel/type value and file
     */
    private function tags(string $tag, string $kind, string $file): array
    {
        preg_match_all("/<{$tag} [^>]*>/", $this->html(), $matches);

        return array_values(array_filter(
            $matches[0],
            fn (string $html) => str_contains($html, "\"{$kind}\"") && str_contains($html, $file)
        ));
    }
}
