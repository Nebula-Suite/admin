<?php

declare(strict_types=1);

namespace Nebula\Core\Model\Theme;

use Magento\Framework\View\Design\Theme\ThemeProviderInterface;
use Magento\Framework\View\Design\ThemeInterface;

/**
 * Answers "does this theme belong to the Nebula family?" — `Nebula/backend`
 * itself, or a registered theme whose parent chain reaches it.
 *
 * One service because three places need the same walk and were drifting: the
 * resolver that forces the admin theme, the config select that lists the
 * choices, and the theme switcher's "is Nebula rendering?" answer. The last of
 * those compared the path exactly, so picking a child theme in the switcher
 * (or in Mage-OS's own Admin Theme select, which the switcher mirrors) turned
 * every Nebula plugin off while the child theme kept rendering through the
 * fallback chain — Nebula's shell around stock Magento's grids and forms.
 *
 * Deliberately does not catch. Whether a failed lookup means "fall back",
 * "hide the option" or "keep the old answer" is each caller's decision.
 */
class ThemeLineage
{
    /** The packaged theme every descendant inherits from. */
    public const ROOT_PATH = 'Nebula/backend';

    private const AREA = 'adminhtml';

    /**
     * Parent chains are two or three deep in practice. The cap is not a limit on
     * legitimate nesting, it is a cycle guard: a theme whose parent chain loops
     * would otherwise spin forever inside a plugin that runs on every request.
     */
    private const MAX_DEPTH = 10;

    /**
     * Per-path answers. Some twenty plugins ask on every request and the lookup
     * reads the theme table.
     *
     * @var array<string, bool>
     */
    private array $descends = [];

    public function __construct(private readonly ThemeProviderInterface $themeProvider)
    {
    }

    /**
     * `Nebula/backend` itself, or a registered descendant of it.
     */
    public function isNebulaFamily(string $path): bool
    {
        return $path === self::ROOT_PATH || $this->isDescendant($path);
    }

    /**
     * A registered theme whose parent chain reaches `Nebula/backend` — any depth,
     * not just a direct child. Nebula is not its own descendant.
     */
    public function isDescendant(string $path): bool
    {
        if (isset($this->descends[$path])) {
            return $this->descends[$path];
        }

        $theme = $this->themeProvider->getThemeByFullPath(self::AREA . '/' . $path);

        // getThemeByFullPath() hands back an unloaded model rather than null when
        // the row is absent, so the id is what actually says "this theme exists".
        $registered = $theme instanceof ThemeInterface && $theme->getId();

        return $this->descends[$path] = $registered && $this->descendsFromNebula($theme);
    }

    /**
     * The parent walk on a theme that is already loaded (the config select
     * iterates a collection and has the models in hand).
     */
    public function descendsFromNebula(ThemeInterface $theme): bool
    {
        $target = self::AREA . '/' . self::ROOT_PATH;
        $parent = $theme->getParentTheme();

        for ($depth = 0; $depth < self::MAX_DEPTH && $parent instanceof ThemeInterface; $depth++) {
            if ($parent->getFullPath() === $target) {
                return true;
            }

            $parent = $parent->getParentTheme();
        }

        return false;
    }
}
