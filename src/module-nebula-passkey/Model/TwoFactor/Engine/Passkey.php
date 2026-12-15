<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\TwoFactor\Engine;

use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use Magento\TwoFactorAuth\Api\EngineInterface;
use Magento\User\Api\Data\UserInterface;
use Nebula\Passkey\Api\V1\AdminAuthenticationVerifierInterface;

/**
 * A passkey, offered to `Magento_TwoFactorAuth` as one of its providers.
 *
 * WHY A PROVIDER RATHER THAN A SECOND GATE
 *
 * This module already owns a WebAuthn implementation and, next door, a TOTP one. What it did not
 * own was a place in the list an administrator is shown when Magento asks them to set up a second
 * factor, so the only answers on offer were an authenticator app and a security key. Registering
 * here puts a passkey among them and leaves the enforcement, the session grant and the per-user
 * activation record where Magento already keeps them.
 *
 * WHY USER VERIFICATION IS NOT REQUIRED HERE, WHERE THE BRIDGE REQUIRES IT
 *
 * {@see \Nebula\Passkey\Model\TwoFactor\AdminTwoFactorBridge} waives the second factor
 * entirely for a passkey SIGN-IN, and may only do that when the authenticator actually verified the
 * user, because it is claiming one ceremony was two factors.
 *
 * This class is the second factor. The first was the password, seconds earlier, in the same
 * session. An assertion that proved only presence is still possession of the enrolled
 * authenticator, which is exactly what a security key contributes and what U2F is accepted for.
 * Demanding user verification on top would hold a passkey to a stricter rule than the provider
 * sitting beside it in the same list.
 */
class Passkey implements EngineInterface
{
    public const CODE = 'nebula_passkey';

    public function __construct(
        private readonly AdminAuthenticationVerifierInterface $authenticationVerifier
    ) {
    }

    /**
     * WebAuthn needs no merchant credentials and no outbound call, so there is nothing to
     * misconfigure and nothing to be down. The provider is available wherever the browser is.
     */
    public function isEnabled(): bool
    {
        return true;
    }

    /**
     * @throws LocalizedException
     */
    public function verify(UserInterface $user, DataObject $request): bool
    {
        $challengeToken = (string) $request->getData('challengeToken');
        $assertionResponse = (string) $request->getData('assertionResponse');

        if ($challengeToken === '' || $assertionResponse === '') {
            return false;
        }

        $result = $this->authenticationVerifier->verify($challengeToken, $assertionResponse);

        // The assertion proves which account the authenticator belongs to. It does not prove that
        // account is the one whose password opened this session, and the two are only the same
        // person when they match. Without this an administrator holding any enrolled authenticator
        // could clear anybody else's second factor.
        return $result->getAdminUserId() === (int) $user->getId();
    }
}
