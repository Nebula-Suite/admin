<?php

declare(strict_types=1);

namespace Nebula\Passkey\Block\Adminhtml\Tfa;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Backend\Model\Auth\Session as BackendAuthSession;
use Magento\Framework\View\Asset\Repository as AssetRepository;
use Magento\TwoFactorAuth\Api\TfaInterface;
use Nebula\Passkey\Model\TwoFactor\Engine\Passkey;

/**
 * "How do you want to secure this account?", shown once, before any second factor exists.
 *
 * Magento has a provider-selection screen already and this is not a replacement for it. That one
 * lists the providers an administrator has ALREADY activated, so they can pick which to be
 * challenged by; it is unreachable while the answer is none of them. Reaching first enrolment,
 * Magento picks the first provider in the list and sends the administrator straight to it, which is
 * a choice made for them out of an order they cannot see.
 *
 * WHY THE OPTIONS DO NOT ALL BEHAVE THE SAME
 *
 * A passkey enrols here, in this session. Every other provider is reached through the emailed
 * configuration link, because `AbstractConfigureAction` requires a token this session does not
 * have, and that is Magento's rule to keep rather than this module's to route around. So the two
 * kinds of option are labelled differently, and the difference is stated on the screen instead of
 * being discovered after a click.
 */
class Select extends Template
{
    protected $_template = 'Nebula_Passkey::tfa/select.phtml';

    public function __construct(
        Context $context,
        private readonly TfaInterface $tfa,
        private readonly BackendAuthSession $authSession,
        private readonly AssetRepository $assetRepository,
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
            $isPasskey = $provider->getCode() === Passkey::CODE;

            $choices[] = [
                'code' => $provider->getCode(),
                'name' => $provider->getName(),
                'icon' => $this->iconUrl($provider->getIcon()),
                'url' => $isPasskey
                    ? $this->getUrl('nebulapasskey/tfa/configure')
                    : $this->getUrl('nebulapasskey/tfa/emaillink', ['provider' => $provider->getCode()]),
                'inline' => $isPasskey,
            ];
        }

        // The passkey first, because it is the one that finishes without leaving the browser.
        usort($choices, static fn (array $a, array $b) => ($b['inline'] <=> $a['inline']));

        return $choices;
    }

    public function getLogoutUrl(): string
    {
        return $this->getUrl('adminhtml/auth/logout');
    }

    /**
     * A provider is free to name an icon this theme does not carry, and a broken image on the
     * sign-in path reads as a broken install. An unresolvable one is dropped instead.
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
