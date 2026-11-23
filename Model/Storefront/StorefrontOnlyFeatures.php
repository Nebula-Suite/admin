<?php

declare(strict_types=1);

namespace Nebula\Core\Model\Storefront;

use Magento\Framework\App\Config\ScopeConfigInterface;

/**
 * Admin features whose data only the Nebula storefront renders.
 *
 * The list is a di.xml argument of plain strings, so a module that is not installed costs nothing
 * and another package (Nebula Pro) joins by adding an item:
 *
 *     <item name="Vendor_Module::menu_id" xsi:type="array">
 *         <item name="label" xsi:type="string" translate="true">Feature name</item>
 *         <item name="action_prefix" xsi:type="string">route_controller_</item>
 *     </item>
 *
 * The key is the admin menu item id. `action_prefix` matches the full action name of the feature's
 * admin pages, which is where the notice shows.
 */
class StorefrontOnlyFeatures
{
    public const XML_PATH_SHOW_ALWAYS = 'nebula/storefront_only/show_menu_always';
    public const XML_PATH_DOCS_URL = 'nebula/storefront_only/docs_url';

    /**
     * @param NebulaStorefrontStores $stores
     * @param ScopeConfigInterface $scopeConfig
     * @param array<string, array<string, mixed>> $features
     */
    public function __construct(
        private readonly NebulaStorefrontStores $stores,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly array $features = []
    ) {
    }

    /**
     * Whether a menu item should be hidden: it is listed, no store view runs Nebula, and the
     * override is off.
     *
     * @param string $menuId
     * @return bool
     */
    public function isMenuHidden(string $menuId): bool
    {
        return isset($this->features[$menuId])
            && !$this->scopeConfig->isSetFlag(self::XML_PATH_SHOW_ALWAYS)
            && !$this->stores->hasNebulaStore();
    }

    /**
     * The feature label for the admin page being rendered, or null when the page is not one.
     *
     * @param string $fullActionName
     * @return string|null
     */
    public function labelForAction(string $fullActionName): ?string
    {
        foreach ($this->features as $feature) {
            $prefix = (string) ($feature['action_prefix'] ?? '');

            if ($prefix !== '' && str_starts_with($fullActionName, $prefix)) {
                return (string) ($feature['label'] ?? '');
            }
        }

        return null;
    }

    /**
     * Folded into the menu block cache key, so a theme change or an override toggle shows up
     * without a block_html flush.
     *
     * @return string
     */
    public function menuCacheKey(): string
    {
        if ($this->features === []) {
            return 'storefront-only:none';
        }

        $hidden = !$this->scopeConfig->isSetFlag(self::XML_PATH_SHOW_ALWAYS) && !$this->stores->hasNebulaStore();

        return 'storefront-only:' . ($hidden ? 'hidden' : 'shown');
    }

    /**
     * @return string
     */
    public function docsUrl(): string
    {
        return trim((string) $this->scopeConfig->getValue(self::XML_PATH_DOCS_URL));
    }
}
