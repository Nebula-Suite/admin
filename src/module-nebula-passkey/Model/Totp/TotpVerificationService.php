<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Totp;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Phrase;
use Nebula\Passkey\Model\Authentication\ClientIpResolver;
use Nebula\Passkey\Model\Authentication\RateLimiter;

/**
 * Answering "prove it is you" with either a TOTP code or a recovery code.
 *
 * One entry point for both, because the person is answering one question. Which kind of thing they
 * typed is this class's problem, not theirs.
 *
 * SUBJECT AGNOSTIC. Every collaborator here either takes the account id as a parameter or is bound
 * per subject in di.xml, so the same class serves a customer and an administrator. The storefront
 * binding is the concrete type; the admin one is `AdminTotpVerificationService`. Nothing about the
 * order of checks, the throttle or the single refusal message differs between them, and those are
 * the parts worth not having twice.
 *
 * ORDER MATTERS. The TOTP code is tried first, and a recovery code is only considered if that
 * fails. The reverse would mean every wrong six-digit code walked the whole recovery table doing
 * deliberately expensive hash comparisons, which turns a typo into work.
 *
 * ONE ANSWER FOR EVERY REFUSAL. A wrong code, a code that was right but already spent, and a
 * rate-limited attempt all say the same thing. "That code was correct but you already used it"
 * tells somebody holding a stolen phone that they have the right secret, which is exactly the fact
 * worth withholding.
 */
class TotpVerificationService
{
    public function __construct(
        private readonly TotpSecretStorage $secretStorage,
        private readonly TotpAuthenticator $authenticator,
        private readonly RecoveryCodes $recoveryCodes,
        private readonly TotpVerificationSessionInterface $totpSession,
        private readonly RateLimiter $rateLimiter,
        private readonly ClientIpResolver $clientIpResolver
    ) {
    }

    public function verify(int $subjectId, string $code): TotpVerificationResult
    {
        $ip = $this->clientIpResolver->resolve();

        // Six digits is 1,000,000 possibilities and a code lives for ninety seconds across the
        // drift window, so throttling is not optional here the way it is on a password field.
        try {
            $this->rateLimiter->checkFailures($ip);
        } catch (LocalizedException $e) {
            return TotpVerificationResult::refused($this->refusal());
        }

        $secret = $this->secretStorage->getSecret($subjectId);
        if ($secret === null || !$this->secretStorage->isConfirmed($subjectId)) {
            return TotpVerificationResult::refused($this->refusal());
        }

        if ($this->acceptTotp($subjectId, $secret, $code)) {
            $this->rateLimiter->resetFailures($ip);
            $this->totpSession->markVerified();

            return TotpVerificationResult::accepted();
        }

        if ($this->recoveryCodes->consume($subjectId, $code)) {
            $this->rateLimiter->resetFailures($ip);
            $this->totpSession->markVerified();

            return TotpVerificationResult::acceptedWithRecoveryCode(
                $this->recoveryCodes->countRemaining($subjectId)
            );
        }

        $this->rateLimiter->recordFailure($ip);

        return TotpVerificationResult::refused($this->refusal());
    }

    /**
     * Verify the code AND claim its time step, treating a lost claim as a refusal.
     *
     * The two are one decision. A code that verifies but whose step cannot be claimed is a code
     * another request is already spending, and accepting it would let one code sign in twice.
     */
    private function acceptTotp(int $subjectId, string $secret, string $code): bool
    {
        $lastUsed = $this->secretStorage->getLastUsedTimestep($subjectId);
        $timestep = $this->authenticator->verify($secret, $code, $lastUsed);

        if ($timestep === null) {
            return false;
        }

        return $this->secretStorage->claimTimestep($subjectId, $timestep, $lastUsed);
    }

    private function refusal(): Phrase
    {
        return __('That code was not correct. Please try again, or use one of your recovery codes.');
    }
}
