<?php

declare(strict_types=1);

namespace Nebula\Core\Model\Config;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Nebula\Core\Model\Config\Source\CategoryViewType;
use Nebula\Core\Model\Config\Source\ConfigNavPosition;
use Nebula\Core\Model\Config\Source\MenuPosition;

class Theme
{
    public const XML_PATH_MENU_POSITION = 'nebula/theme/menu_position';
    public const XML_PATH_CONFIG_NAV_POSITION = 'nebula/theme/config_nav_position';
    public const XML_PATH_SKIN = 'nebula/theme/skin';
    public const XML_PATH_USE_TABBED_EDIT_LAYOUTS = 'nebula/theme/use_tabbed_edit_layouts';
    public const XML_PATH_CATEGORY_VIEW_TYPE = 'nebula/theme/category_view_type';
    public const XML_PATH_SHOW_PAYMENT_RECOMMENDATIONS = 'nebula/theme/show_payment_recommendations';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
    ) {
    }

    public function getMenuPosition(?string $scopeCode = null, string $scopeType = ScopeInterface::SCOPE_STORE): string
    {
        $value = (string) $this->scopeConfig->getValue(
            self::XML_PATH_MENU_POSITION,
            $scopeType,
            $scopeCode
        );

        return $value !== '' ? $value : MenuPosition::SIDEBAR;
    }

    /**
     * Where the Configuration page's section menu sits. An unknown stored value
     * falls back to the sidebar rather than rendering a page with no menu at
     * all: this is chrome, and being wrong about it must not cost navigation.
     */
    public function getConfigNavPosition(
        ?string $scopeCode = null,
        string $scopeType = ScopeInterface::SCOPE_STORE
    ): string {
        $value = (string) $this->scopeConfig->getValue(
            self::XML_PATH_CONFIG_NAV_POSITION,
            $scopeType,
            $scopeCode
        );

        return in_array(
            $value,
            [ConfigNavPosition::SIDEBAR, ConfigNavPosition::RAIL, ConfigNavPosition::TOOLBAR],
            true
        ) ? $value : ConfigNavPosition::SIDEBAR;
    }

    public function getSkin(?string $scopeCode = null, string $scopeType = ScopeInterface::SCOPE_STORE): string
    {
        return (string) $this->scopeConfig->getValue(
            self::XML_PATH_SKIN,
            $scopeType,
            $scopeCode
        );
    }

    public function isTabbedEditLayoutsEnabled(
        ?string $scopeCode = null,
        string $scopeType = ScopeInterface::SCOPE_STORE
    ): bool {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_USE_TABBED_EDIT_LAYOUTS,
            $scopeType,
            $scopeCode
        );
    }

    public function getCategoryViewType(
        ?string $scopeCode = null,
        string $scopeType = ScopeInterface::SCOPE_STORE
    ): string {
        $value = (string) $this->scopeConfig->getValue(
            self::XML_PATH_CATEGORY_VIEW_TYPE,
            $scopeType,
            $scopeCode
        );

        return $value !== '' ? $value : CategoryViewType::TABBED_SIDEBAR;
    }

    /**
     * Whether the pure-marketing sub-blocks on the admin Payment Methods page
     * (Mollie "Hyvä's Top Pick", the "Go to Payment Services" dashboard link)
     * are shown. Hidden by default. The real Adobe/PayPal payment config is
     * never affected by this flag.
     */
    public function isPaymentRecommendationsEnabled(
        ?string $scopeCode = null,
        string $scopeType = ScopeInterface::SCOPE_STORE
    ): bool {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_SHOW_PAYMENT_RECOMMENDATIONS,
            $scopeType,
            $scopeCode
        );
    }

    /**
     * @deprecated Use getCategoryViewType() instead.
     */
    public function isCategoryRefreshEnabled(
        ?string $scopeCode = null,
        string $scopeType = ScopeInterface::SCOPE_STORE
    ): bool {
        return $this->getCategoryViewType($scopeCode, $scopeType) !== CategoryViewType::TABBED_SIDEBAR;
    }
}
