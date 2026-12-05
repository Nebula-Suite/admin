<?php

declare(strict_types=1);

namespace Nebula\Passkey\Block\Adminhtml\Tfa;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Backend\Model\Auth\Session as BackendAuthSession;
use Magento\User\Model\User;
use Nebula\Passkey\Controller\Adminhtml\Totp\Confirm;
use Nebula\Passkey\Model\Config\AdminRelyingParty;
use Nebula\Passkey\Model\Totp\AdminTwoStep;
use Nebula\Passkey\Model\Totp\QrCodeRenderer;

/**
 * Enrolment screen: the QR code and secret, or the recovery codes right after confirming.
 */
class TotpConfigure extends Template
{
    protected $_template = 'Nebula_Passkey::tfa/totp-configure.phtml';

    /** @var string[]|null */
    private ?array $freshCodes = null;

    /**
     * @param Context $context
     * @param AdminTwoStep $twoStep
     * @param BackendAuthSession $authSession
     * @param AdminRelyingParty $relyingParty
     * @param QrCodeRenderer $qrCodeRenderer
     * @param array $data
     */
    public function __construct(
        Context $context,
        private readonly AdminTwoStep $twoStep,
        private readonly BackendAuthSession $authSession,
        private readonly AdminRelyingParty $relyingParty,
        private readonly QrCodeRenderer $qrCodeRenderer,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Recovery codes are shown once: read here, then gone from the session.
     *
     * @return string[]
     */
    public function getFreshRecoveryCodes(): array
    {
        if ($this->freshCodes === null) {
            $codes = $this->authSession->getData(Confirm::FRESH_CODES_KEY);
            $this->authSession->unsetData(Confirm::FRESH_CODES_KEY);
            $this->freshCodes = is_array($codes) ? array_map('strval', $codes) : [];
        }

        return $this->freshCodes;
    }

    /**
     * @return string|null
     */
    public function getQrCodeDataUri(): ?string
    {
        $user = $this->authSession->getUser();
        if (!$user instanceof User || $user->getId() === null) {
            return null;
        }

        $uri = $this->twoStep->provisioningUri(
            (int) $user->getId(),
            (string) $user->getUserName(),
            $this->relyingParty->getName()
        );

        return $uri === null ? null : $this->qrCodeRenderer->asDataUri($uri);
    }

    /**
     * @return string|null
     */
    public function getEnrolmentSecret(): ?string
    {
        $user = $this->authSession->getUser();

        return $user instanceof User && $user->getId() !== null
            ? $this->twoStep->enrolmentSecret((int) $user->getId())
            : null;
    }

    /**
     * @return string
     */
    public function getPostUrl(): string
    {
        return $this->getUrl('nebulapasskey/tfa/totpconfigurepost');
    }

    /**
     * @return string
     */
    public function getSelectUrl(): string
    {
        return $this->getUrl('nebulapasskey/tfa/select');
    }

    /**
     * @return string
     */
    public function getDashboardUrl(): string
    {
        return $this->getUrl('adminhtml/dashboard');
    }

    /**
     * @return string
     */
    public function getLogoutUrl(): string
    {
        return $this->getUrl('adminhtml/auth/logout');
    }
}
