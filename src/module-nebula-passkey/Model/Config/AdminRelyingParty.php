<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Config;

use Magento\Backend\Model\UrlInterface as BackendUrl;
use Magento\Framework\App\Config\ScopeConfigInterface;

/**
 * The relying party administrators register against: the admin base URL's host.
 */
class AdminRelyingParty extends RelyingParty
{
    public const XML_PATH_RP_ID = 'nebula_passkey/general/rp_id';
    public const XML_PATH_RP_NAME = 'nebula_passkey/general/rp_name';

    private const DEFAULT_RP_NAME = 'Nebula Admin';

    public function __construct(
        ScopeConfigInterface $scopeConfig,
        private readonly BackendUrl $backendUrl
    ) {
        parent::__construct($scopeConfig);
    }

    protected function getBaseUrl(): string
    {
        return (string) $this->backendUrl->getBaseUrl();
    }

    protected function getIdConfigPath(): string
    {
        return self::XML_PATH_RP_ID;
    }

    protected function getNameConfigPath(): string
    {
        return self::XML_PATH_RP_NAME;
    }

    protected function getDefaultName(): string
    {
        return self::DEFAULT_RP_NAME;
    }
}
