<?php

declare(strict_types=1);

namespace Nebula\ThemeSwitcher\Helper;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Nebula\Core\Model\Theme\ThemeLineage;
use Throwable;

class Config
{
    public const XML_PATH_ENABLED = 'nebula_theme_switcher/general/enabled';

    /**
     * Our own authoritative path — defaults to 'Nebula/backend' via config.xml.
     * Avoids inheriting MageOS_ThemeAdminhtmlSwitcher's default of MageOS/m137-admin-theme
     * from the shared admin/system_admin_design/active_theme path.
     */
    public const XML_PATH_ACTIVE_THEME = 'nebula_theme_switcher/general/active_theme';

    /**
     * MageOS_ThemeAdminhtmlSwitcher's path, which is also a field in Stores > Configuration.
     * We do not read it — our plugin runs last and would override whatever it says — so it is
     * kept in step with ours instead, and a merchant editing that field is mirrored back onto
     * ours. Left to drift, it reports a theme the admin is not rendering.
     */
    public const XML_PATH_SHARED_ACTIVE_THEME = 'admin/system_admin_design/active_theme';

    public const NEBULA_THEME_PATH = ThemeLineage::ROOT_PATH;

    /**
     * Answers already given this request, per configured path. Some twenty plugins
     * ask on every request; the family check reads the theme table.
     *
     * @var array<string, bool>
     */
    private array $nebulaActive = [];

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly ThemeLineage $lineage
    ) {}

    public function isEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_ENABLED,
            ScopeConfigInterface::SCOPE_TYPE_DEFAULT
        );
    }

    public function getActiveTheme(): string
    {
        return (string) $this->scopeConfig->getValue(
            self::XML_PATH_ACTIVE_THEME,
            ScopeConfigInterface::SCOPE_TYPE_DEFAULT
        );
    }

    /**
     * Whether Nebula is what renders — so whether Nebula's plugins should run.
     *
     * True when no override is set, when the configured theme is Nebula, and when
     * it is a registered CHILD of Nebula. Null/empty means Nebula (default state —
     * ForceAdminTheme wins). A child theme renders through Nebula's fallback chain
     * and needs Nebula's grids, forms and menu exactly as the parent does; before
     * the lineage check, choosing one here (or in Mage-OS's own Admin Theme select,
     * which is mirrored onto this path) switched every Nebula plugin off and left
     * Nebula's shell around stock Magento pages.
     */
    public function isNebulaActive(): bool
    {
        // A disabled switcher overrides nothing (OverrideForceAdminTheme checks the same flag),
        // so whatever value the field still holds, Nebula — or the resolver's pick — renders.
        // Six plugins and observers gate on this method without consulting isEnabled()
        // themselves; answering from the stale value here stripped the bundles and filtered
        // Nebula's layout out from under a page that was rendering Nebula.
        if (!$this->isEnabled()) {
            return true;
        }

        $theme = $this->getActiveTheme();
        if ($theme === '' || $theme === self::NEBULA_THEME_PATH) {
            return true;
        }

        return $this->nebulaActive[$theme] ??= $this->isNebulaDescendant($theme);
    }

    private function isNebulaDescendant(string $theme): bool
    {
        try {
            return $this->lineage->isDescendant($theme);
        } catch (Throwable $e) {
            // The theme table cannot be read, so nothing can be verified — and nothing is
            // going to render either. Keep the exact-match answer rather than promote an
            // unknown path to Nebula.
            return false;
        }
    }
}
