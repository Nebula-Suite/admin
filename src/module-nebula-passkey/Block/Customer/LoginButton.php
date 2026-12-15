<?php

declare(strict_types=1);

namespace Nebula\Passkey\Block\Customer;

use Magento\Framework\View\Element\Template;

/**
 * The "sign in with a passkey" affordance on the storefront login form.
 */
class LoginButton extends Template
{
    public function getOptionsUrl(): string
    {
        return $this->getUrl('nebulapasskey/passkey/options');
    }

    public function getVerifyUrl(): string
    {
        return $this->getUrl('nebulapasskey/passkey/verify');
    }

    public function getPasskeyCoreUrl(): string
    {
        return $this->getViewFileUrl('Nebula_Passkey::js/passkey-core.js');
    }
}
