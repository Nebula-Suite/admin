<?php

declare(strict_types=1);

namespace Nebula\ThemeSwitcher\Plugin;

use Nebula\Core\Block\Menu;
use Nebula\ThemeSwitcher\Helper\Config;

/**
 * Places the switcher inside the rendered admin menu, for both Nebula and legacy admin themes.
 *
 * The menu HTML this receives is not final and is not only ours: `toHtml()` is a popular plugin
 * target, and whatever runs at a lower sortOrder has already appended to it. Mirasvit_Core appends
 * a <script> block at the default sortOrder of 0, which put its markup past the end of the menu
 * and left this plugin's end-anchored patterns matching nothing.
 *
 * So anchors are searched for by position and never matched against the end of the subject, and a
 * search that finds nothing still emits the switcher. Placement is cosmetic; presence is not. In a
 * legacy theme this control is the only route back to Nebula, and dropping it strands the admin
 * there with no way out short of the CLI.
 */
class AppendLegacyMenuSwitcher
{
    /** Nebula's sidebar footer: the version line, and the footer that holds it. */
    private const NEBULA_VERSION_MARKER = '<div class="px-3 pt-2 pb-1 nebula-menu-text">';
    private const NEBULA_FOOTER_MARKER = 'nebula-sidebar-footer';

    public function __construct(
        private readonly Config $config
    ) {}

    public function afterToHtml(Menu $subject, string $result): string
    {
        $switcherHtml = $subject->getChildHtml('siteation_admin_theme_switcher');
        if (trim($switcherHtml) === '') {
            return $result;
        }

        $position = $this->config->isNebulaActive()
            ? $this->findNebulaPosition($result)
            : $this->findLegacyPosition($result);

        if ($position === null) {
            return $result . $switcherHtml;
        }

        return substr($result, 0, $position) . $switcherHtml . substr($result, $position);
    }

    /**
     * The end of the menu's top-level list, so the switcher becomes its last item: the last </ul>
     * that closes before the menu's </nav>. Submenu lists close earlier, and anything a foreign
     * plugin appended sits after the </nav> and so cannot be mistaken for either.
     */
    private function findLegacyPosition(string $html): ?int
    {
        $navEnd = strpos($html, '</nav>');
        if ($navEnd === false) {
            return null;
        }

        $listEnd = strrpos(substr($html, 0, $navEnd), '</ul>');

        return $listEnd === false ? null : $listEnd;
    }

    /**
     * Above the version line in Nebula's sidebar footer, or first in that footer when the version
     * line is not there. Two anchors rather than one because the version line is decoration that a
     * redesign may drop, while the footer is the structure the switcher belongs to.
     */
    private function findNebulaPosition(string $html): ?int
    {
        $versionStart = strpos($html, self::NEBULA_VERSION_MARKER);
        if ($versionStart !== false) {
            return $versionStart;
        }

        $footerStart = strpos($html, self::NEBULA_FOOTER_MARKER);
        if ($footerStart === false) {
            return null;
        }

        $footerTagEnd = strpos($html, '>', $footerStart);

        return $footerTagEnd === false ? null : $footerTagEnd + 1;
    }
}
