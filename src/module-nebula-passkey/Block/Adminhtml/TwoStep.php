<?php

declare(strict_types=1);

namespace Nebula\Passkey\Block\Adminhtml;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Backend\Model\Auth\Session as BackendAuthSession;
use Magento\Framework\Data\Form\FormKey;
use Magento\User\Model\User;
use Nebula\Passkey\Controller\Adminhtml\Totp\Confirm;
use Nebula\Passkey\Model\Config\AdminRelyingParty;
use Nebula\Passkey\Model\Totp\AdminTwoStep;
use Nebula\Passkey\Model\Totp\QrCodeRenderer;

/**
 * What the two-step page needs to render: which of the three states it is in, and the one-time
 * things that belong to the state it is in.
 *
 * THREE STATES, NOT A FLAG. Off, enrolling and on are genuinely different pages: off offers to
 * start, enrolling shows a QR code and asks for proof, on offers recovery codes and a way to stop.
 * Collapsing them into "is it on" is what produces a page that shows a QR code for a factor that is
 * already working.
 */
class TwoStep extends Template
{
    protected $_template = 'Nebula_Passkey::totp/index.phtml';

    public function __construct(
        Context $context,
        private readonly AdminTwoStep $twoStep,
        private readonly BackendAuthSession $authSession,
        private readonly AdminRelyingParty $relyingParty,
        private readonly QrCodeRenderer $qrCodeRenderer,
        private readonly FormKey $passkeyFormKey,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function isOn(): bool
    {
        $adminUserId = $this->adminUserId();

        return $adminUserId !== null && $this->twoStep->isOn($adminUserId);
    }

    public function isEnrolling(): bool
    {
        $adminUserId = $this->adminUserId();

        return $adminUserId !== null && $this->twoStep->isEnrolling($adminUserId);
    }

    /**
     * The QR code for the enrolment in progress, as a data URI, or null when not enrolling.
     *
     * A data URI rather than a generated image file, because the secret would otherwise exist as a
     * readable image somewhere on disk or behind a URL, and the whole point of the secret is that
     * it lives in exactly one place.
     */
    public function getQrCodeDataUri(): ?string
    {
        $adminUserId = $this->adminUserId();
        if ($adminUserId === null) {
            return null;
        }

        $uri = $this->twoStep->provisioningUri(
            $adminUserId,
            $this->accountLabel(),
            $this->relyingParty->getName()
        );

        return $uri === null ? null : $this->qrCodeRenderer->asDataUri($uri);
    }

    /**
     * The secret in text, for manual entry, or null when not enrolling.
     */
    public function getEnrolmentSecret(): ?string
    {
        $adminUserId = $this->adminUserId();

        return $adminUserId === null ? null : $this->twoStep->enrolmentSecret($adminUserId);
    }

    /**
     * Recovery codes to show ONCE, cleared from the session as they are read.
     *
     * Read-and-clear rather than read-then-clear-later: a refresh must not show them again. They
     * are in clear here and nowhere else, because the stored form is a hash.
     *
     * @return string[]
     */
    public function consumeFreshRecoveryCodes(): array
    {
        $codes = $this->authSession->getData(Confirm::FRESH_CODES_KEY);
        $this->authSession->unsetData(Confirm::FRESH_CODES_KEY);

        return is_array($codes) ? array_map('strval', $codes) : [];
    }

    public function getRemainingRecoveryCodeCount(): int
    {
        $adminUserId = $this->adminUserId();

        return $adminUserId === null ? 0 : $this->twoStep->remainingRecoveryCodes($adminUserId);
    }

    public function getActionUrl(string $action): string
    {
        return $this->getUrl('nebulapasskey/totp/' . $action);
    }

    public function getFormKey(): string
    {
        return $this->passkeyFormKey->getFormKey();
    }

    /**
     * What the authenticator app lists this entry as.
     *
     * The username rather than the id, because it is read by a person choosing between entries, and
     * an administrator with two accounts would otherwise see the same label twice.
     */
    private function accountLabel(): string
    {
        $user = $this->authSession->getUser();

        return $user instanceof User ? (string) $user->getUserName() : '';
    }

    private function adminUserId(): ?int
    {
        $user = $this->authSession->getUser();

        return $user instanceof User && $user->getId() !== null ? (int) $user->getId() : null;
    }
}
