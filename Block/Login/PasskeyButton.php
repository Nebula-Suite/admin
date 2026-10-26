<?php

declare(strict_types=1);

namespace Nebula\Passkey\Block\Login;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\Data\Form\FormKey;

class PasskeyButton extends Template
{
    protected $_template = 'Nebula_Passkey::login/passkey-button.phtml';

    private FormKey $passkeyFormKey;

    public function __construct(
        Context $context,
        FormKey $passkeyFormKey,
        array $data = []
    ) {
        $this->passkeyFormKey = $passkeyFormKey;
        parent::__construct($context, $data);
    }

    public function getOptionsUrl(): string
    {
        return $this->getUrl('nebulapasskey/auth/options');
    }

    public function getVerifyUrl(): string
    {
        return $this->getUrl('nebulapasskey/auth/verify');
    }

    public function getFormKey(): string
    {
        return $this->passkeyFormKey->getFormKey();
    }

    public function getPasskeyCoreUrl(): string
    {
        return $this->getViewFileUrl('Nebula_Passkey::js/passkey-core.js');
    }
}
