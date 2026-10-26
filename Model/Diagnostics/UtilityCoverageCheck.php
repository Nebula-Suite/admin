<?php

declare(strict_types=1);

namespace Nebula\Component\Model\Diagnostics;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\Module\Dir;
use Magento\Framework\Module\Dir\Reader as DirReader;
use Magento\Framework\Module\ModuleListInterface;
use Nebula\Component\Model\Css\ProjectStylesheet;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Throwable;

/**
 * The contract behind "write Tailwind in your module's admin templates":
 * every raw utility an enabled module's adminhtml markup uses must be emitted
 * by a stylesheet the page actually loads.
 *
 * Nebula ships ONE compiled stylesheet. It contains the utilities the theme's
 * own build saw — Nebula's modules, and whatever `build-css.mjs --project`
 * was pointed at. A third-party module that uses a seven-column grid utility
 * in a template nobody scanned gets no error anywhere: not from PHP, not from the console,
 * not from phpcs or phpunit. The page just renders slightly wrong. This check
 * is the detector. It works whichever way a module solves it — scanned into a
 * project build, or shipping the classes in a stylesheet of its own under
 * `view/adminhtml/web/**\/*.css`, which counts as emitted for that module.
 *
 * Read-only and filesystem-only: it never boots the layout or the object
 * manager's view stack, so it runs from `nebula:doctor` and from CI alike.
 */
class UtilityCoverageCheck
{
    /**
     * Where the resolver reads the configured admin theme. Declared as
     * `Nebula\Core\Model\Theme\AdminThemeResolver::CONFIG_PATH`; this module
     * does not depend on that one, so the string is repeated here.
     */
    private const THEME_CONFIG_PATH = 'nebula/theme/admin_theme';

    private const PACKAGED_THEME = 'Nebula/backend';

    private const AREA = 'adminhtml';

    private const STYLESHEET = 'web/css/dist/app.css';

    /** Admin markup only; storefront templates belong to another build. */
    private const MARKUP_EXTENSIONS = ['phtml', 'js', 'html'];

    /**
     * @param string[] $ignoredVendors Module-name prefixes whose markup Nebula does not style:
     *        core's legacy pages carry core's classes. DI-configurable.
     * @param string[] $notRenderedByNebula Path suffixes of templates drawn only under a
     *        LEGACY admin theme, for which Nebula's stylesheet is the wrong oracle. Each
     *        entry needs a reason where it is configured — a silent exclusion is how a check
     *        stops meaning anything.
     */
    public function __construct(
        private readonly ModuleListInterface $moduleList,
        private readonly DirReader $dirReader,
        private readonly ComponentRegistrarInterface $componentRegistrar,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly UtilityScanner $scanner,
        private readonly ProjectStylesheet $projectStylesheet,
        private readonly array $ignoredVendors = ['Magento_', 'MageOS_'],
        private readonly array $notRenderedByNebula = [
            // Drawn only when an administrator has switched AWAY from Nebula; styled by
            // Magento's backend CSS and its own BEM classes, not by app.css.
            'view/adminhtml/templates/sidebar/theme-switcher-legacy.phtml',
        ]
    ) {
    }

    /**
     * @param list<string>|null $onlyModules restrict to these module names (still must be enabled)
     * @return array{
     *     stylesheet: ?string,
     *     emitted: int,
     *     modules: list<array{
     *         module: string,
     *         files: int,
     *         used: int,
     *         missing: array<string, list<string>>
     *     }>
     * }
     */
    public function findings(?array $onlyModules = null): array
    {
        $stylesheet = $this->servedStylesheet();
        $emitted = $stylesheet === null ? [] : $this->scanner->classesDefinedIn($this->read($stylesheet));

        $modules = [];
        foreach ($this->moduleList->getNames() as $module) {
            if ($onlyModules !== null && !in_array($module, $onlyModules, true)) {
                continue;
            }

            if ($this->isIgnoredVendor($module)) {
                continue;
            }

            $viewDir = $this->adminViewDir($module);
            if ($viewDir === null) {
                continue;
            }

            $inspected = $this->inspect($module, $viewDir, $emitted);
            if ($inspected['files'] > 0) {
                $modules[] = $inspected;
            }
        }

        return ['stylesheet' => $stylesheet, 'emitted' => count($emitted), 'modules' => $modules];
    }

    /**
     * @param array<string, true> $emitted
     * @return array{module: string, files: int, used: int, missing: array<string, list<string>>}
     */
    private function inspect(string $module, string $viewDir, array $emitted): array
    {
        // A module may ship its own stylesheet instead of leaning on the theme's utility
        // layer; whatever it defines there counts as emitted for its own markup.
        $own = [];
        foreach ($this->filesUnder($viewDir, ['css']) as $sheet) {
            $own += $this->scanner->classesDefinedIn($this->read($sheet));
        }

        $used = [];
        $files = 0;
        foreach ($this->filesUnder($viewDir, self::MARKUP_EXTENSIONS) as $file) {
            if ($this->isNotRenderedByNebula($file)) {
                continue;
            }

            $files++;
            $relative = substr($file, strlen($viewDir) + 1);
            foreach ($this->scanner->utilitiesUsedIn($this->read($file)) as $token) {
                $used[$token][] = $relative;
            }
        }

        $missing = [];
        foreach ($used as $token => $where) {
            if (!isset($emitted[$token]) && !isset($own[$token])) {
                $missing[$token] = $where;
            }
        }

        ksort($missing);

        return ['module' => $module, 'files' => $files, 'used' => count($used), 'missing' => $missing];
    }

    /**
     * The stylesheet the admin actually loads: the install-built one when
     * `nebula:css:build` produced it, else a configured child theme's own
     * `css/dist/app.css` when it ships one (the static fallback serves it
     * instead of the parent's), otherwise the packaged theme's.
     */
    private function servedStylesheet(): ?string
    {
        // An install-built stylesheet (nebula:css:build) is what the root template serves
        // while it exists, so it is the oracle while it exists.
        // (A required argument on purpose: Magento's DI does not inject an optional object
        // parameter, and an optional one here silently kept the packaged file as the oracle.)
        if ($this->projectStylesheet->isBuilt()) {
            return $this->projectStylesheet->outputPath();
        }

        $candidates = [self::PACKAGED_THEME];
        try {
            $configured = trim((string) $this->scopeConfig->getValue(self::THEME_CONFIG_PATH));
        } catch (Throwable) {
            $configured = '';
        }

        if ($configured !== '' && $configured !== self::PACKAGED_THEME) {
            array_unshift($candidates, $configured);
        }

        foreach ($candidates as $themePath) {
            $dir = $this->componentRegistrar->getPath(ComponentRegistrar::THEME, self::AREA . '/' . $themePath);
            if ($dir !== null && is_file($dir . '/' . self::STYLESHEET)) {
                return $dir . '/' . self::STYLESHEET;
            }
        }

        return null;
    }

    private function adminViewDir(string $module): ?string
    {
        try {
            $dir = $this->dirReader->getModuleDir(Dir::MODULE_VIEW_DIR, $module) . '/' . self::AREA;
        } catch (Throwable) {
            return null;
        }

        return is_dir($dir) ? $dir : null;
    }

    /**
     * @param string[] $extensions
     * @return list<string>
     */
    private function filesUnder(string $dir, array $extensions): array
    {
        $files = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS)
        );

        /** @var SplFileInfo $info */
        foreach ($iterator as $info) {
            if ($info->isFile() && in_array(strtolower($info->getExtension()), $extensions, true)) {
                $files[] = $info->getPathname();
            }
        }

        sort($files);

        return $files;
    }

    private function isIgnoredVendor(string $module): bool
    {
        foreach ($this->ignoredVendors as $prefix) {
            if (str_starts_with($module, $prefix)) {
                return true;
            }
        }

        return false;
    }

    private function isNotRenderedByNebula(string $file): bool
    {
        foreach ($this->notRenderedByNebula as $suffix) {
            if (str_ends_with($file, $suffix)) {
                return true;
            }
        }

        return false;
    }

    private function read(string $file): string
    {
        $content = @file_get_contents($file);

        return $content === false ? '' : $content;
    }
}
