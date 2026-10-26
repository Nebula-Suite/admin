<?php

declare(strict_types=1);

namespace Nebula\Core\Plugin;

use Nebula\Core\Api\V1\AdminThemeStateInterface;
use Nebula\Core\Model\Config\Source\CategoryViewType;
use Nebula\Core\Model\Config\Theme;
use Nebula\Form\Block\EavForm;

/**
 * Swap the category edit form definition based on the configured view type.
 */
class UseCategoryRefreshForm
{
    private const DEFAULT_FORM_ID = 'catalog_category_edit';
    private const REFRESHED_FORM_ID = 'catalog_category_edit_refresh';
    private const UNIFIED_FORM_ID = 'catalog_category_edit_unified';
    private const TABBED_SIDEBAR_FORM_ID = 'catalog_category_edit_tabbed_sidebar';

    public function __construct(
        private readonly Theme $themeConfig,
        private readonly AdminThemeStateInterface $themeState,
    ) {
    }

    public function afterGetFormId(EavForm $subject, string $result): string
    {
        // The subject is a Nebula form block, which a legacy admin theme never renders — its
        // layout updates are filtered out before they reach the page. This guard is the same
        // question every other Nebula opinion asks, kept here so a gap in that filter cannot
        // quietly swap a form definition under Magento's own theme.
        if (!$this->themeState->isNebulaRendering()) {
            return $result;
        }

        if ($result !== self::DEFAULT_FORM_ID) {
            return $result;
        }

        $viewType = $this->themeConfig->getCategoryViewType();

        return match ($viewType) {
            CategoryViewType::REFRESHED => self::REFRESHED_FORM_ID,
            CategoryViewType::UNIFIED => self::UNIFIED_FORM_ID,
            CategoryViewType::TABBED_SIDEBAR => self::TABBED_SIDEBAR_FORM_ID,
            default => $result,
        };
    }
}
