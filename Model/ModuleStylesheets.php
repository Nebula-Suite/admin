<?php

declare(strict_types=1);

namespace Nebula\Component\Model;

use Magento\Framework\Module\Dir;
use Magento\Framework\Module\Dir\Reader as DirReader;
use Magento\Framework\Module\ModuleListInterface;
use Throwable;

/**
 * The stylesheets modules ship for Nebula's admin by convention: one
 * `view/adminhtml/web/css/module.css` per module, loaded on every admin page
 * BEFORE the theme's compiled stylesheet, and before the merchant skin.
 *
 * This is the build-free half of CSS extensibility. A module that cannot or
 * will not be scanned into a Tailwind build (`build-css.mjs --project`) writes
 * plain CSS over the `--nebula-*` tokens — the same thing
 * `NebulaLandingPage/web/css/workflow.css` already does through a layout
 * `<css src>` — and the file is picked up by name, with no layout XML and no
 * build step. `nebula:css:check` already counts a module's own stylesheet as
 * emitted for that module, so the two halves agree.
 *
 * **The path is `module.css`, mirroring the storefront** (`nft-core`'s
 * `ModuleAsset\Registry` collects `view/frontend/web/css/module.css`). It was
 * `css/nebula.css` between 2026-09-18 and 2026-09-19 and no module ever
 * shipped that name, so the rename carries no migration. One convention across
 * both areas is the point: a vendor learns the contract once.
 *
 * **A module can no longer override the theme by cascade, and that is a removed
 * capability rather than an oversight.** Owner decision 2026-09-19 on #186: the
 * theme wins ties in both areas, so these tags are emitted before `app.css`
 * exactly as the storefront emits them before its bundle. A module that needs
 * to beat a theme rule needs SPECIFICITY, not order — scope the selector to
 * your own container. Nothing relied on the old order: zero modules shipped the
 * file while it held.
 *
 * Discovery is a filesystem stat per enabled module, memoised per request;
 * the same cost SkinLoader already pays for its skins.
 */
class ModuleStylesheets
{
    public const FILE = 'css/module.css';

    private const AREA = 'adminhtml';

    /** @var list<string>|null */
    private ?array $ids = null;

    public function __construct(
        private readonly ModuleListInterface $moduleList,
        private readonly DirReader $dirReader
    ) {
    }

    /**
     * Asset ids in module-list order, e.g. `Acme_Grid::css/module.css`, ready
     * for `getViewFileUrl()` / `<css src>`.
     *
     * @return list<string>
     */
    public function ids(): array
    {
        if ($this->ids !== null) {
            return $this->ids;
        }

        $ids = [];
        foreach ($this->moduleList->getNames() as $module) {
            try {
                $file = $this->dirReader->getModuleDir(Dir::MODULE_VIEW_DIR, $module)
                    . '/' . self::AREA . '/web/' . self::FILE;
            } catch (Throwable) {
                // A module the list knows but the registrar does not (mid-uninstall). Nothing to load.
                continue;
            }

            if (is_file($file)) {
                $ids[] = $module . '::' . self::FILE;
            }
        }

        return $this->ids = $ids;
    }
}
