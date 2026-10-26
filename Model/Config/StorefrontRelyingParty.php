<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Config;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * The relying party customers register against: the current store's base URL host.
 *
 * Separate from the admin's, and deliberately so even on the many installs where both resolve to
 * the same host. A customer credential must not be assertable against the admin, and an install
 * that later moves its admin onto its own domain must not invalidate every customer's passkey as a
 * side effect.
 *
 * Store scope, not website scope. The base URL is a store-view setting in Magento, and a merchant
 * running two store views on two domains has two origins; a customer's authenticator is bound to
 * the one they registered on. The rp id override exists for exactly the case where those should
 * share a credential, and it is validated as a parent of the store's host.
 */
class StorefrontRelyingParty extends RelyingParty
{
    public const XML_PATH_RP_ID = 'nebula_passkey/frontend/rp_id';
    public const XML_PATH_RP_NAME = 'nebula_passkey/frontend/rp_name';

    public function __construct(
        ScopeConfigInterface $scopeConfig,
        private readonly StoreManagerInterface $storeManager
    ) {
        parent::__construct($scopeConfig);
    }

    protected function getBaseUrl(): string
    {
        return (string) $this->storeManager->getStore()->getBaseUrl(UrlInterface::URL_TYPE_WEB);
    }

    protected function getIdConfigPath(): string
    {
        return self::XML_PATH_RP_ID;
    }

    protected function getNameConfigPath(): string
    {
        return self::XML_PATH_RP_NAME;
    }

    /**
     * The store name, so an authenticator prompt says the shop the customer thinks they are on
     * rather than the name of a Magento module.
     */
    protected function getDefaultName(): string
    {
        $name = trim((string) $this->storeManager->getStore()->getName());

        return $name !== '' ? $name : 'Store Account';
    }
}
