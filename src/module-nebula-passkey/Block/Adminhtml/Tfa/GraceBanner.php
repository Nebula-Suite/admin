<?php

declare(strict_types=1);

namespace Nebula\Passkey\Block\Adminhtml\Tfa;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Backend\Model\Auth\Session as BackendAuthSession;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\User\Model\User;
use Nebula\Passkey\Model\TwoFactor\AdminSetupGate;
use Nebula\Passkey\Model\TwoFactor\TimeLeftLabel;

/**
 * The banner on every admin page while an administrator is in their setup grace period.
 *
 * Renders nothing outside it. `Magento_TwoFactorAuth` is asked about first, because this block is
 * on every admin page and the setup gate behind it cannot be built while that module is off.
 */
class GraceBanner extends Template
{
    private const TFA_MODULE = 'Magento_TwoFactorAuth';

    /**
     * @var string
     */
    protected $_template = 'Nebula_Passkey::tfa/grace-banner.phtml';

    private ?int $secondsLeft = null;

    /**
     * @param \Magento\Backend\Block\Template\Context $context
     * @param \Magento\Backend\Model\Auth\Session $authSession
     * @param \Magento\Framework\Module\Manager $moduleManager
     * @param \Nebula\Passkey\Model\TwoFactor\AdminSetupGate $setupGate A proxy, see di.xml
     * @param \Nebula\Passkey\Model\TwoFactor\TimeLeftLabel $timeLeftLabel
     * @param array $data
     */
    public function __construct(
        Context $context,
        private readonly BackendAuthSession $authSession,
        private readonly ModuleManager $moduleManager,
        private readonly AdminSetupGate $setupGate,
        private readonly TimeLeftLabel $timeLeftLabel,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * @return int
     */
    public function getSecondsLeft(): int
    {
        if ($this->secondsLeft === null) {
            $user = $this->authSession->isLoggedIn() ? $this->authSession->getUser() : null;
            $this->secondsLeft = $user instanceof User && $this->moduleManager->isEnabled(self::TFA_MODULE)
                ? $this->setupGate->graceSecondsLeft($user, time())
                : 0;
        }

        return $this->secondsLeft;
    }

    /**
     * @return string
     */
    public function getTimeLeft(): string
    {
        return (string) $this->timeLeftLabel->format($this->getSecondsLeft());
    }

    /**
     * @return string
     */
    public function getSetupUrl(): string
    {
        return $this->getUrl('nebulapasskey/tfa/select');
    }

    /**
     * @return string
     */
    protected function _toHtml()
    {
        return $this->getSecondsLeft() > 0 ? parent::_toHtml() : '';
    }
}
