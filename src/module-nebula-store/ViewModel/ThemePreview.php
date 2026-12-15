<?php

declare(strict_types=1);

namespace Nebula\Store\ViewModel;

use Magento\Framework\View\Design\Theme\Image\PathInterface;
use Magento\Framework\View\Design\Theme\ThemeProviderInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Resolves a theme's preview image URL for the themes grid and the theme view
 * page.
 *
 * The URL is not guessable from the theme code. Magento copies the file named
 * in `theme.xml` into `pub/media/theme/preview` under a generated name and
 * stores that name in `theme.preview_image`, so the URL is the media base plus
 * that name. An earlier version of the grid snippet built a
 * `Magento_Theme::<theme_path>/<file>` *static* URL instead, and every preview
 * on the themes grid 404'd.
 *
 * The row id rather than the row's `preview_image` is what gets passed in,
 * because this then reduces to core's own `Theme\Image::getPreviewImageUrl()`
 * and inherits its placeholder behaviour. `getThemeById()` is cached, so a
 * twenty-row grid is not twenty queries.
 */
class ThemePreview implements ArgumentInterface
{
    public function __construct(
        private readonly ThemeProviderInterface $themeProvider,
        private readonly PathInterface $themeImagePath
    ) {
    }

    /**
     * URL of a theme's preview image, or of the placeholder core ships when the
     * theme has none.
     */
    public function getPreviewUrl(int|string|null $themeId): string
    {
        if ($themeId === null || $themeId === '') {
            return $this->themeImagePath->getPreviewImageDefaultUrl();
        }

        $theme = $this->themeProvider->getThemeById((int) $themeId);

        if (!$theme || !$theme->getId() || !$theme->getPreviewImage()) {
            return $this->themeImagePath->getPreviewImageDefaultUrl();
        }

        return $this->themeImagePath->getPreviewImageUrl($theme);
    }

    /**
     * Whether the theme has a preview image of its own, as opposed to falling
     * back to the placeholder. Lets a caller say "no preview" rather than show
     * a grey box.
     */
    public function hasPreview(int|string|null $themeId): bool
    {
        if ($themeId === null || $themeId === '') {
            return false;
        }

        $theme = $this->themeProvider->getThemeById((int) $themeId);

        return (bool) ($theme && $theme->getId() && $theme->getPreviewImage());
    }
}
