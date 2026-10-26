<?php

declare(strict_types=1);

namespace Nebula\Component\Model\Diagnostics;

use Magento\Framework\Module\Dir;
use Magento\Framework\Module\Dir\Reader as DirReader;
use Magento\Framework\Module\ModuleListInterface;
use Throwable;

/**
 * Enabled modules that style the admin through Less, which Nebula never compiles.
 *
 * `view/adminhtml/web/css/source/_module.less` is the Magento-idiomatic way to style an admin UI,
 * and under Nebula it produces NOTHING: the admin theme does not inherit the Luma-era Less
 * pipeline, so the file is never compiled, nothing errors and nothing is logged. The screen renders
 * unstyled and it reads as the vendor shipping a broken page. Magmodules is where it surfaced
 * (Nebula-Admin#164, contained on one screen by #173); this is the fence so it is a warning rather
 * than a discovery (#186).
 *
 * **It warns and does not fail**, by owner decision 2026-09-19. Shipping Less is not an error on
 * the vendor's part, it is a route that used to work; the install's owner needs to know which
 * extension is affected, not a red build.
 *
 * WHY THIS LIVES IN A COMMAND AND NOT IN A GATE
 *
 * The population that meets this defect is third-party modules on a merchant's install. A
 * `nebula-gates` row sees only repositories that install `qoliber/nebula-dev-tools`, which no
 * third party does, and reaches them through a pin bump; a unit test here sees only this
 * repository's own modules, which will never ship Less. Neither can see a single affected
 * extension. `nebula:css:check` walks the enabled modules of the install it runs on, which IS the
 * population, so that is where the warning goes. The detection itself is unit-tested, which is a
 * different thing from the gate living in a test.
 *
 * The route this points people at is `view/adminhtml/web/css/module.css`, collected by
 * {@see \Nebula\Component\Model\ModuleStylesheets}, which mirrors the storefront's
 * contract and needs no build step.
 */
class UncompiledLessCheck
{
    /** The Magento-idiomatic admin stylesheet entry, relative to a module's view directory. */
    public const LESS_ENTRY = 'adminhtml/web/css/source/_module.less';

    /**
     * Core ships this file almost everywhere, and that is not news.
     *
     * Measured on a real install 2026-09-19: 14 enabled modules ship admin Less, and 12 of them
     * are `Magento_*` — PageBuilder, ReCaptchaAdminUi, PaymentServices, MediaGallery and so on.
     * Nebula replaces those screens by design, so naming them is 86% noise in a warning whose
     * whole value is being read. The two that mattered were `AvS_ScopeHint` and
     * `PayPal_Braintree`, which is exactly the population #186 is about.
     *
     * Counted rather than dropped: a number nobody has to act on still says the check looked.
     */
    public const CORE_PREFIX = 'Magento_';

    public function __construct(
        private readonly ModuleListInterface $moduleList,
        private readonly DirReader $dirReader
    ) {
    }

    /**
     * The findings split into the ones somebody can act on and the ones they cannot.
     *
     * @return array{third_party: array<string, string>, core: array<string, string>}
     */
    public function partition(): array
    {
        $third = [];
        $core = [];

        foreach ($this->findings() as $module => $path) {
            if (str_starts_with($module, self::CORE_PREFIX)) {
                $core[$module] = $path;
                continue;
            }

            $third[$module] = $path;
        }

        return ['third_party' => $third, 'core' => $core];
    }

    /**
     * Module name => the module-relative path of the Less file it ships, in module-list order.
     *
     * Named rather than counted, because "one module ships Less" sends somebody looking through
     * every extension they have installed.
     *
     * @return array<string, string>
     */
    public function findings(): array
    {
        $found = [];

        foreach ($this->moduleList->getNames() as $module) {
            try {
                $viewDir = $this->dirReader->getModuleDir(Dir::MODULE_VIEW_DIR, $module);
            } catch (Throwable) {
                // A module the list knows but the registrar does not (mid-uninstall).
                continue;
            }

            if (is_file($viewDir . '/' . self::LESS_ENTRY)) {
                $found[$module] = 'view/' . self::LESS_ENTRY;
            }
        }

        return $found;
    }
}
