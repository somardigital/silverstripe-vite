<?php

namespace Somar\Vite;

use InvalidArgumentException;
use SilverStripe\Control\SimpleResourceURLGenerator;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Manifest\ModuleResource;

/**
 * Prevent adding the nonce suffix to vite resources. This prevents the same
 * file being loaded multiple times.
 */
class ResourceURLGenerator extends SimpleResourceURLGenerator
{
    use Configurable;

    /**
     * Disable adding the nonce suffix to given resources
     */
    private static array $disabled_nonce_paths = [];

    /**
     * Runtime list of paths to disable nonce for.
     *
     * This is used for files discovered from manifests during a request.
     *
     * @var array<string,bool>
     */
    private static array $runtimeDisabledNoncePaths = [];

    public function addDisabledNoncePath(string $path): void
    {
        ResourceURLGenerator::$runtimeDisabledNoncePaths[$path] = true;
    }

    public function removeDisabledNoncePath(string $path): void
    {
        unset(ResourceURLGenerator::$runtimeDisabledNoncePaths[$path]);
    }

    /**
     * Return the URL for a resource, prefixing with Director::baseURL() and suffixing with a nonce
     *
     * @param string|ModuleResource $relativePath File or directory path relative to BASE_PATH
     * @throws InvalidArgumentException If the resource doesn't exist
     */
    public function urlForResource($relativePath): string
    {
        // Don't override for module resources
        if ($relativePath instanceof ModuleResource) {
            return parent::urlForResource($relativePath);
        }

        // If the path is not disabled, use the default behaviour
        $disabledConfigured = in_array($relativePath, (array) $this->config()->get('disabled_nonce_paths'), true);
        $disabledRuntime = !empty(ResourceURLGenerator::$runtimeDisabledNoncePaths[$relativePath]);

        if (!$disabledConfigured && !$disabledRuntime) {
            return parent::urlForResource($relativePath);
        }

        // Disable nonce
        $nonceStyle = $this->getNonceStyle();
        $this->setNonceStyle(null);

        // Perform main function
        $url = parent::urlForResource($relativePath);

        // Reset style back to previous
        $this->setNonceStyle($nonceStyle);

        return $url;
    }
}
