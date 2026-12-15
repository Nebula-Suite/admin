<?php

declare(strict_types=1);

namespace Nebula\Core\Plugin;

use Magento\Framework\App\Area;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\File;
use Magento\Framework\View\Layout\File\Collector\Aggregated;

/**
 * Nebula's admin layout XML belongs to Nebula's theme, and this is what makes that true.
 *
 * `AdminThemeStateInterface` already stands Nebula's DI preferences and plugins down when another
 * admin theme is rendering. Layout XML could not ask the same question: a module's layout merges
 * into every theme in its area and has no native condition, so nineteen modules' worth of
 * `<referenceBlock template="Nebula_Theme::...">` followed the merchant into Magento's
 * admin theme and Mage-OS's, where the `nebula-*` stylesheet that styles it does not load. That
 * is #105, and the visible half of it — raw definition lists, unstyled tables, a stepper rendering
 * under someone else's theme — is the milder half.
 *
 * The other half is `Nebula_Theme::default.xml`, which removes six core `js/bootstrap`
 * files. Nebula removes them because it is parentless and has no RequireJS in the head for them to
 * use; the stock themes DO put RequireJS ahead of them, so under those themes the removals took
 * away files that worked. Order create, customer edit, the category tree and System Config were
 * losing script the theme they were rendering under still wanted.
 *
 * So the gate is at the one place every layout file passes through, rather than in 143 files that
 * cannot express it. Two things deliberately stay ungated, and both are explicitly exempt: the theme
 * switcher, which is how you get back, and the passkey module, which is how you get in. Neither
 * replaces a core screen. The storefront modules (`Nebula_Storefront*`, and `Nebula_Nft*` until a shop has run setup:upgrade, plus the demo skins) are exempt too: their admin
 * files add fields to core forms (the category form) and belong to the storefront, not to this
 * theme. The prefix list is a constructor argument so a Pro package can join the
 * gate and a merchant can leave it.
 */
class ScopeAdminLayoutToNebula
{
    private const NEBULA_THEME = 'Nebula/backend';

    /**
     * @param array<int, string> $gatedModulePrefixes
     */
    public function __construct(
        private readonly array $gatedModulePrefixes = ['Nebula_', 'Qoliber_Nebula'],
        private readonly array $ungatedModules = ['Nebula_ThemeSwitcher', 'Nebula_Passkey'],
        private readonly array $ungatedModulePrefixes = ['Nebula_Multiblog', 'Nebula_Storefront', 'Nebula_Nft']
    ) {
    }

    /**
     * @param \Magento\Framework\View\Layout\File\Collector\Aggregated $subject
     * @param \Magento\Framework\View\File[] $result
     * @param \Magento\Framework\View\Design\ThemeInterface $theme
     * @param string $filePath
     * @return \Magento\Framework\View\File[]
     */
    public function afterGetFiles(
        Aggregated $subject,
        array $result,
        ThemeInterface $theme,
        $filePath
    ): array {
        // The collector is one object for every area. An admin request that emulates the frontend
        // — a CMS preview, a newsletter preview — builds a frontend theme's layout through this
        // same instance, and none of this applies to it.
        if ($theme->getArea() !== Area::AREA_ADMINHTML) {
            return $result;
        }

        if ($this->inheritsNebula($theme)) {
            return $result;
        }

        return array_values(
            array_filter($result, fn (File $file): bool => !$this->isGated((string) $file->getModule()))
        );
    }

    /**
     * A merchant theme with `<parent>Nebula/backend</parent>` loads Nebula's stylesheet, so it is
     * a Nebula theme for this purpose. `getInheritedThemes()` includes the theme itself.
     */
    private function inheritsNebula(ThemeInterface $theme): bool
    {
        foreach ($theme->getInheritedThemes() as $ancestor) {
            if ($ancestor->getCode() === self::NEBULA_THEME) {
                return true;
            }
        }

        return $theme->getCode() === self::NEBULA_THEME;
    }

    private function isGated(string $module): bool
    {
        if (in_array($module, $this->ungatedModules, true)) {
            return false;
        }
        foreach ($this->ungatedModulePrefixes as $prefix) {
            if (str_starts_with($module, $prefix)) {
                return false;
            }
        }
        foreach ($this->gatedModulePrefixes as $prefix) {
            if (str_starts_with($module, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
