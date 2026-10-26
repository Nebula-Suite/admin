<?php

declare(strict_types=1);

namespace Nebula\Passkey\Block\Adminhtml;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\Data\Form\FormKey;

/**
 * The challenge form. Deliberately almost nothing.
 *
 * The page an administrator meets when they are locked out of everything else is not the place for
 * navigation, shortcuts or help links, because every one of them is a route the gate is about to
 * redirect back here. What it needs is the field, the button and the way out, and the way out is
 * the sign-out link the admin chrome already renders.
 */
class TwoStepChallenge extends Template
{
    protected $_template = 'Nebula_Passkey::totp/challenge.phtml';

    public function __construct(
        Context $context,
        private readonly FormKey $passkeyFormKey,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function getVerifyUrl(): string
    {
        return $this->getUrl('nebulapasskey/totp/verify');
    }

    public function getFormKey(): string
    {
        return $this->passkeyFormKey->getFormKey();
    }
}
