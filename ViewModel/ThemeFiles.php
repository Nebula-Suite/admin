<?php

declare(strict_types=1);

namespace Nebula\Store\ViewModel;

use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\View\Design\Theme\ThemeProviderInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Whether a theme row's claimed directory is actually installed.
 *
 * The failure this exists to pre-empt is a storefront 500 reading
 * `Required parameter 'theme_dir' was not passed`, thrown from the view fallback on the first
 * template lookup after such a theme is selected. Nothing in that sentence says the theme's files
 * are missing, and the distance between the two sent a careful reading of the framework as far as
 * a proposed framework patch (`Siteation/nebula-frontend#190`).
 *
 * The state is manufactured by Magento itself: `Theme\Registration::checkPhysicalThemes()` takes a
 * physical theme whose files have vanished, flips its type to virtual and touches nothing else, so
 * the row keeps a `theme_path` naming a directory that is not there. It arrives with any database
 * restored onto an install that does not carry the theme's files, which is the sample-data path,
 * the dump-into-a-fresh-install path and the hand-a-client-a-copy path.
 *
 * A WELL-FORMED VIRTUAL THEME MUST NEVER BE FLAGGED. Magento creates one with `theme_path` null
 * (`Theme\Domain\Physical::createVirtualTheme()`), so `getFullPath()` is null and it defers to its
 * physical parent. That is what a skin is and it works. The guard is the empty-path check below,
 * before the registrar is asked anything.
 *
 * `siteation:nft:theme-audit` in `Siteation\NftCore` answers the same question from the console and
 * also names the scopes that select such a row. This is the half that is on the path of somebody
 * standing in the admin about to choose a theme. It shares no code with that command on purpose:
 * the test is one `ComponentRegistrar` call, and Nebula-Admin does not require the storefront
 * package.
 */
class ThemeFiles implements ArgumentInterface
{
    public function __construct(
        private readonly ThemeProviderInterface $themeProvider,
        private readonly ComponentRegistrarInterface $componentRegistrar
    ) {
    }

    /**
     * True when the row names a directory this install does not have.
     *
     * @param int|string|null $themeId the row's `theme_id`
     */
    public function claimsMissingDirectory(int|string|null $themeId): bool
    {
        $fullPath = $this->fullPath($themeId);

        if ($fullPath === '') {
            return false;
        }

        return $this->componentRegistrar->getPath(ComponentRegistrar::THEME, $fullPath) === null;
    }

    /**
     * The `<area>/<vendor>/<theme>` a row claims, or an empty string when it claims none.
     *
     * Resolved from the id rather than read off the row, for the reason ThemePreview resolves the
     * preview image from the id: the registrar is keyed by full path, the grid column carries only
     * `theme_path`, and `getThemeById()` is cached so a twenty-row grid is not twenty queries.
     */
    private function fullPath(int|string|null $themeId): string
    {
        if ($themeId === null || $themeId === '') {
            return '';
        }

        // getThemeById() never returns null: an unknown id gets an unloaded theme model back
        // (ThemeProvider::getThemeById), so the id is what says whether the row exists.
        $theme = $this->themeProvider->getThemeById((int) $themeId);

        if (!$theme->getId()) {
            return '';
        }

        return (string) $theme->getFullPath();
    }
}
