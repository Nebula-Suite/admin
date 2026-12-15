<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\TwoFactor;

use Magento\TwoFactorAuth\Api\TfaInterface;
use Magento\User\Model\User;

/**
 * Whether an administrator still has to set up a second factor, and for how long that can wait.
 *
 * "Has to set up" is the condition Magento's own gate uses to send somebody to first enrolment:
 * the install names providers for them and none of those is active yet. An administrator with any
 * active provider is never in grace, so the window only ever postpones enrolment and never a
 * challenge.
 *
 * Holds `TfaInterface`, so callers outside `Magento_TwoFactorAuth`'s own screens take it as a proxy
 * and ask the module manager first.
 */
class AdminSetupGate
{
    /**
     * @param \Magento\TwoFactorAuth\Api\TfaInterface $tfa
     * @param \Nebula\Passkey\Model\TwoFactor\SetupGracePeriod $gracePeriod
     */
    public function __construct(
        private readonly TfaInterface $tfa,
        private readonly SetupGracePeriod $gracePeriod
    ) {
    }

    /**
     * @param int $userId
     * @return bool
     */
    public function needsSetup(int $userId): bool
    {
        $providers = $this->tfa->getUserProviders($userId);

        return $providers !== [] && count($this->tfa->getProvidersToActivate($userId)) === count($providers);
    }

    /**
     * Seconds of grace this administrator has left; 0 when it is over or does not apply.
     *
     * @param \Magento\User\Model\User $user
     * @param int $now Unix timestamp
     * @return int
     */
    public function graceSecondsLeft(User $user, int $now): int
    {
        $userId = (int) $user->getId();
        if ($userId === 0 || !$this->needsSetup($userId)) {
            return 0;
        }

        return $this->gracePeriod->secondsLeft((string) $user->getData('created'), $now);
    }

    /**
     * Seconds the administrator may enter the admin with a password alone.
     *
     * Same window as graceSecondsLeft(), and it also covers an install that forces no provider at
     * all. Magento's gate sends that administrator to a configuration screen with nothing to
     * configure, so without the window nobody could get in; once it closes the gate applies as before.
     *
     * @param \Magento\User\Model\User $user
     * @param int $now Unix timestamp
     * @return int
     */
    public function loginGraceSecondsLeft(User $user, int $now): int
    {
        $userId = (int) $user->getId();
        if ($userId !== 0 && $this->tfa->getUserProviders($userId) === []) {
            return $this->gracePeriod->secondsLeft((string) $user->getData('created'), $now);
        }

        return $this->graceSecondsLeft($user, $now);
    }
}
