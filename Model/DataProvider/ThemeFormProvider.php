<?php

declare(strict_types=1);

namespace Nebula\Store\Model\DataProvider;

use Magento\Framework\View\Design\Theme\ThemeProviderInterface;
use Nebula\Component\Api\V1\DataProviderInterface;

/**
 * Loads one theme into the NebulaForm fields for the theme view page.
 *
 * The page is a view, not an editor: core only ever writes `theme_title` back
 * (see `Theme\Save::extractMutableData`) and only for a *virtual* theme. Every
 * theme in a stock install is physical, `isEditable()` is false for all of
 * them, and 2.4.9 ships no way to create a virtual one, so the form declares
 * `settings.readOnly` and this provider is a reader.
 *
 * `parent_title` is resolved here rather than in the template because the
 * parent is a second theme record, and a form field wants a string.
 */
class ThemeFormProvider implements DataProviderInterface
{
    public function __construct(
        private readonly ThemeProviderInterface $themeProvider
    ) {
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function getData(array $config, array $params = []): array
    {
        $entityId = $params['entityId'] ?? null;

        if ($entityId === null || $entityId === '') {
            return [];
        }

        $theme = $this->themeProvider->getThemeById((int) $entityId);

        if (!$theme || !$theme->getId()) {
            return [];
        }

        return [
            'theme_id' => $theme->getId(),
            'theme_title' => $theme->getThemeTitle(),
            'theme_path' => $theme->getThemePath(),
            'area' => $theme->getArea(),
            'parent_title' => $this->parentTitle($theme->getParentId()),
            'preview_image' => $theme->getPreviewImage(),
        ];
    }

    private function parentTitle(mixed $parentId): string
    {
        if (!$parentId) {
            return (string) __('None');
        }

        $parent = $this->themeProvider->getThemeById((int) $parentId);

        return $parent && $parent->getId() ? (string) $parent->getThemeTitle() : (string) __('None');
    }
}
