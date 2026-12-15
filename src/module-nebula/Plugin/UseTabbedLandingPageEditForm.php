<?php

declare(strict_types=1);

namespace Nebula\Core\Plugin;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Nebula\Core\Api\V1\AdminThemeStateInterface;
use Nebula\Core\Model\Config\Theme;
use Nebula\Form\Block\Form;

/**
 * Swap the landing page edit form definition to the tabbed variant when enabled.
 *
 * Unlike the CMS page and CMS block swaps beside it, the entity here belongs to an optional module.
 * That costs nothing: the plugin trades one form id string for another and type-hints no landing
 * page class, so it is inert on an install that does not have the module. The alternative — the
 * toggle living in the landing page module — would mean either duplicating the theme-state guard or
 * taking a dependency on this module for it, and would scatter a config group that a merchant reads
 * as one list.
 */
class UseTabbedLandingPageEditForm
{
    private const DEFAULT_FORM_ID = 'nebula_landing_page_edit';
    private const TABBED_FORM_ID = 'nebula_landing_page_edit_tabs';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly AdminThemeStateInterface $themeState,
    ) {
    }

    public function afterGetFormId(Form $subject, string $result): string
    {
        // The subject is a Nebula form block, which a legacy admin theme never renders —
        // its layout updates are filtered out before they reach the page. This guard is the
        // same question every other Nebula opinion asks, kept here so a gap in that filter
        // cannot quietly swap a form definition under Magento's own theme.
        if (!$this->themeState->isNebulaRendering()) {
            return $result;
        }

        if ($result !== self::DEFAULT_FORM_ID) {
            return $result;
        }

        if (!$this->scopeConfig->isSetFlag(Theme::XML_PATH_USE_TABBED_EDIT_LAYOUTS)) {
            return $result;
        }

        return self::TABBED_FORM_ID;
    }
}
