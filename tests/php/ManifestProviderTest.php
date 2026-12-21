<?php

use SilverStripe\Core\Injector\Injector;
use SilverStripe\Dev\SapphireTest;
use Somar\Vite\ManifestProvider;

class ManifestProviderTest extends SapphireTest
{
    protected ManifestProvider $manifestProvider;

    protected array $testManifest;

    protected function setUp(): void
    {
        parent::setUp();

        $this->manifestProvider = Injector::inst()->get(ManifestProvider::class);
        $this->manifestProvider->setBuildPath('tests/resources');

        $this->testManifest = json_decode(
            file_get_contents(__DIR__ . '/../resources/manifest.json'),
            true
        ) ?: [];

        $this->manifestProvider->setManifest($this->testManifest);
    }

    public function testGetManifestReturnsArray(): void
    {
        $this->assertIsArray($this->manifestProvider->getManifest());
    }

    public function testResolveResourceReturnsNullForUnknownResource(): void
    {
        $this->assertNull($this->manifestProvider->resolveResource('unknown_resource.js'));
    }

    public function testResolveResourceReturnsArrayForKnownResource(): void
    {
        $this->assertIsArray($this->manifestProvider->resolveResource('themes/app/src/js/main.js'));
    }

    public function testResolvePathReturnsNullForEmptyResource(): void
    {
        $this->assertNull($this->manifestProvider->resolvePath(''));
    }

    public function testResolvePathReturnsStringForValidResource(): void
    {
        $this->assertIsString($this->manifestProvider->resolvePath('themes/app/src/js/main.js'));
    }

    public function testResolveURLReturnsNullForEmptyResource(): void
    {
        $this->assertNull($this->manifestProvider->resolveURL(''));
    }

    public function testResolveURLReturnsStringForValidResource(): void
    {
        $this->assertIsString($this->manifestProvider->resolveURL('themes/app/src/js/main.js'));
    }
}
