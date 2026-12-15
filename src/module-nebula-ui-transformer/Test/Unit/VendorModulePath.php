<?php

declare(strict_types=1);

namespace Nebula\UiTransformer\Test\Unit;

use Composer\Autoload\ClassLoader;

/**
 * Locates a real vendor module on disk, for the transformer tests that read
 * core's own `ui_component` and layout XML as their fixture.
 *
 * Two things were wrong with doing this by hand, and they hid each other.
 *
 * **The base path.** `dirname(__DIR__, 8)` counts directories up from the test
 * file, which is only the install root when the package sits inside it. This
 * package is a Composer *path* repository, symlinked in, so `__DIR__` resolves
 * into the checkout and eight levels up lands somewhere in the developer's home
 * directory. `BP` would be right but is not defined in a unit run. The install
 * root is instead derived from the autoloader that is running the test: Composer
 * puts `ClassLoader.php` at `<root>/vendor/composer/`, so three levels up is the
 * root, symlinks or not.
 *
 * **The vendor name.** The paths were hardcoded to `vendor/mage-os/module-cms`.
 * Mage-OS ships modules under `mage-os/`, Adobe's distribution under `magento/`,
 * and the same test has to pass on both. Both are tried.
 *
 * If neither exists the test skips rather than fails: a missing core module is
 * a statement about the install, not about the code under test, and a suite
 * that cries wolf about its environment is the thing this whole gate is for.
 */
trait VendorModulePath
{
    /**
     * @param string $module Module directory name, e.g. `module-cms`.
     * @return string Absolute path, guaranteed to exist.
     */
    private function vendorModulePath(string $module): string
    {
        foreach (['magento', 'mage-os'] as $vendor) {
            $path = $this->installRoot() . '/vendor/' . $vendor . '/' . $module;
            if (is_dir($path)) {
                return $path;
            }
        }

        self::markTestSkipped(sprintf(
            'Neither vendor/magento/%s nor vendor/mage-os/%s is installed.',
            $module,
            $module
        ));
    }

    private function installRoot(): string
    {
        if (defined('BP')) {
            return (string) BP;
        }

        $loader = (new \ReflectionClass(ClassLoader::class))->getFileName();

        // <root>/vendor/composer/ClassLoader.php → <root>
        return dirname((string) $loader, 3);
    }
}
