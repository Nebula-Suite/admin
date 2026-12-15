<?php

declare(strict_types=1);

namespace Nebula\Passkey\Block\Adminhtml\Tfa;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Backend\Model\Auth\Session as BackendAuthSession;
use Magento\Framework\View\Asset\Repository as AssetRepository;
use Magento\TwoFactorAuth\Api\TfaInterface;
use Magento\TwoFactorAuth\Model\Provider\Engine\Google;
use Magento\User\Model\User;
use Nebula\Passkey\Model\TwoFactor\AdminSetupGate;
use Nebula\Passkey\Model\TwoFactor\Engine\Passkey;
use Nebula\Passkey\Model\TwoFactor\Engine\Totp;
use Nebula\Passkey\Model\TwoFactor\SetupMailNotice;
use Nebula\Passkey\Model\TwoFactor\TimeLeftLabel;

/**
 * "How do you want to secure this account?", shown before any second factor exists.
 *
 * Magento has a provider-selection screen already and this is not a replacement for it. That one
 * lists the providers an administrator has ALREADY activated, so they can pick which to be
 * challenged by; it is unreachable while the answer is none of them. Reaching first enrolment,
 * Magento picks the first provider in the list and sends the administrator straight to it, which is
 * a choice made for them out of an order they cannot see.
 *
 * WHY THE OPTIONS DO NOT ALL BEHAVE THE SAME
 *
 * A passkey and an authenticator app are set up here, in this session. Any other provider is
 * configured from the emailed link, and the emailed link is offered for everything as a fallback.
 * The difference is stated on each option instead of being discovered after a click, and when a
 * mail is sent the screen says where to and when, or that it failed.
 */
class Select extends Template
{
    /**
     * @var string
     */
    protected $_template = 'Nebula_Passkey::tfa/select.phtml';

    /**
     * @param \Magento\Backend\Block\Template\Context $context
     * @param \Magento\TwoFactorAuth\Api\TfaInterface $tfa
     * @param \Magento\Backend\Model\Auth\Session $authSession
     * @param \Magento\Framework\View\Asset\Repository $assetRepository
     * @param \Nebula\Passkey\Model\TwoFactor\AdminSetupGate $setupGate
     * @param \Nebula\Passkey\Model\TwoFactor\SetupMailNotice $mailNotice
     * @param \Nebula\Passkey\Model\TwoFactor\TimeLeftLabel $timeLeftLabel
     * @param array $data
     */
    public function __construct(
        Context $context,
        private readonly TfaInterface $tfa,
        private readonly BackendAuthSession $authSession,
        private readonly AssetRepository $assetRepository,
        private readonly AdminSetupGate $setupGate,
        private readonly SetupMailNotice $mailNotice,
        private readonly TimeLeftLabel $timeLeftLabel,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * @return array<int, array{code: string, name: string, icon: string, url: string, inline: bool}>
     */
    public function getChoices(): array
    {
        $userId = (int) $this->authSession->getUser()->getId();
        $choices = [];

        foreach ($this->tfa->getProvidersToActivate($userId) as $provider) {
            $code = $provider->getCode();
            $url = match ($code) {
                Passkey::CODE => $this->getUrl('nebulapasskey/tfa/configure'),
                Totp::CODE => $this->getUrl('nebulapasskey/tfa/totpconfigure'),
                Google::CODE => $this->getUrl('nebulapasskey/tfa/authenticator'),
                default => $this->getUrl('nebulapasskey/tfa/emaillink'),
            };

            $choices[] = [
                'code' => $code,
                'name' => $provider->getName(),
                'icon' => $this->iconUrl($provider->getIcon()),
                'url' => $url,
                'inline' => in_array($code, [Passkey::CODE, Totp::CODE, Google::CODE], true),
            ];
        }

        // The passkey first: it needs nothing but this browser and the device it runs on.
        usort(
            $choices,
            static fn (array $a, array $b) => ($b['code'] === Passkey::CODE) <=> ($a['code'] === Passkey::CODE)
        );

        return $choices;
    }

    /**
     * The last setup mail's outcome, with its time already in the admin's locale and timezone.
     *
     * @return array{status: string, email: string, time: string}|null
     */
    public function getMailNotice(): ?array
    {
        $notice = $this->mailNotice->get();
        if ($notice === null) {
            return null;
        }

        return [
            'status' => $notice['status'],
            'email' => $notice['email'],
            'time' => $this->_localeDate->formatDateTime(
                new \DateTime('@' . (int) $notice['at']),
                \IntlDateFormatter::NONE,
                \IntlDateFormatter::SHORT
            ),
        ];
    }

    /**
     * Seconds of setup grace this administrator has left; 0 once it is over.
     *
     * @return int
     */
    public function getGraceSecondsLeft(): int
    {
        $user = $this->authSession->getUser();

        return $user instanceof User ? $this->setupGate->graceSecondsLeft($user, time()) : 0;
    }

    /**
     * @param int $seconds
     * @return string
     */
    public function formatTimeLeft(int $seconds): string
    {
        return (string) $this->timeLeftLabel->format($seconds);
    }

    /**
     * @return string
     */
    public function getEmailLinkUrl(): string
    {
        return $this->getUrl('nebulapasskey/tfa/emaillink');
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

    /**
     * A provider is free to name an icon this theme does not carry, and a broken image on the
     * sign-in path reads as a broken install. An unresolvable one is dropped instead.
     *
     * @param string $icon
     * @return string
     */
    private function iconUrl(string $icon): string
    {
        if ($icon === '') {
            return '';
        }

        try {
            return $this->assetRepository->getUrl($icon);
        } catch (\Exception $e) {
            return '';
        }
    }
}
