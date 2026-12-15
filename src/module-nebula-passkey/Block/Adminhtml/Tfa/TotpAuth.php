<?php

declare(strict_types=1);

namespace Nebula\Passkey\Block\Adminhtml\Tfa;

use Magento\Backend\Block\Template;

/**
 * The code field of the authenticator challenge.
 */
class TotpAuth extends Template
{
    protected $_template = 'Nebula_Passkey::tfa/totp-auth.phtml';

    /**
     * @return string
     */
    public function getPostUrl(): string
    {
        return $this->getUrl('nebulapasskey/tfa/totpauthpost');
    }

    /**
     * @return string
     */
    public function getLogoutUrl(): string
    {
        return $this->getUrl('adminhtml/auth/logout');
    }
}
