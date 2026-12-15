<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\TwoFactor\Engine;

use Magento\Framework\DataObject;
use Magento\TwoFactorAuth\Api\EngineInterface;
use Magento\User\Api\Data\UserInterface;
use Nebula\Passkey\Model\Totp\TotpVerificationService;

/**
 * Nebula's authenticator app, offered to `Magento_TwoFactorAuth` as one of its providers.
 *
 * Verification is the standalone gate's own service, so the replay guard, the rate limiter and the
 * single use recovery codes apply here unchanged: a recovery code is accepted in the same field.
 */
class Totp implements EngineInterface
{
    public const CODE = 'nebula_totp';

    /**
     * @param TotpVerificationService $verificationService Bound to the admin tables in di.xml.
     */
    public function __construct(private readonly TotpVerificationService $verificationService)
    {
    }

    /**
     * Nothing to configure and nothing outbound, so always available.
     *
     * @return bool
     */
    public function isEnabled(): bool
    {
        return true;
    }

    /**
     * @param UserInterface $user
     * @param DataObject $request Carries the code as `tfa_code`, like Magento's own Google provider.
     * @return bool
     */
    public function verify(UserInterface $user, DataObject $request): bool
    {
        $code = trim((string) $request->getData('tfa_code'));
        if ($code === '') {
            return false;
        }

        return $this->verificationService->verify((int) $user->getId(), $code)->accepted;
    }
}
