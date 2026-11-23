<?php

declare(strict_types=1);

namespace Nebula\Core\Block\Adminhtml\Notice;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Nebula\Core\Model\Storefront\NebulaStorefrontStores;
use Nebula\Core\Model\Storefront\StorefrontOnlyFeatures;

/**
 * The notice on a storefront-only feature's admin pages, naming the store views that will not
 * render the feature because their theme is not a Nebula theme.
 *
 * Renders nothing on other pages, and nothing when every active store view runs Nebula.
 */
class StorefrontOnly extends Template
{
    /**
     * @var string
     */
    protected $_template = 'Nebula_Core::notice/storefront-only.phtml';

    /**
     * @param Context $context
     * @param StorefrontOnlyFeatures $features
     * @param NebulaStorefrontStores $stores
     * @param array $data
     */
    public function __construct(
        Context $context,
        private readonly StorefrontOnlyFeatures $features,
        private readonly NebulaStorefrontStores $stores,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * The feature this page belongs to, or null.
     *
     * @return string|null
     */
    public function getFeatureLabel(): ?string
    {
        return $this->features->labelForAction((string) $this->getRequest()->getFullActionName());
    }

    /**
     * Names of the active store views whose theme is not a Nebula theme.
     *
     * @return string[]
     */
    public function getStoreNames(): array
    {
        return array_map(
            static fn ($store): string => (string) $store->getName(),
            $this->stores->nonNebulaStores()
        );
    }

    /**
     * @return string
     */
    public function getDocsUrl(): string
    {
        return $this->features->docsUrl();
    }

    /**
     * @return string
     */
    protected function _toHtml()
    {
        if ($this->getFeatureLabel() === null || $this->getStoreNames() === []) {
            return '';
        }

        return parent::_toHtml();
    }
}
