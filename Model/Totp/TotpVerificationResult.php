<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Totp;

use Magento\Framework\Phrase;

/**
 * What happened when a customer answered the challenge.
 *
 * A value object rather than a boolean, because the caller has to distinguish three outcomes that a
 * boolean flattens into two: accepted, accepted BY SPENDING A RECOVERY CODE, and refused. The middle
 * one needs saying out loud. A customer who has just burned one of ten codes should be told, and
 * told how many are left, or they will discover the shortage at the worst possible moment.
 *
 * The refusal carries its message so that every refusing path in the service produces the same
 * words. Building the message at the call site is how "wrong code" and "already used" end up
 * phrased differently, and the difference is the disclosure.
 */
final class TotpVerificationResult
{
    private function __construct(
        public readonly bool $accepted,
        public readonly bool $recoveryCodeUsed,
        public readonly int $recoveryCodesRemaining,
        public readonly ?Phrase $message
    ) {
    }

    public static function accepted(): self
    {
        return new self(true, false, 0, null);
    }

    public static function acceptedWithRecoveryCode(int $remaining): self
    {
        return new self(true, true, $remaining, null);
    }

    public static function refused(Phrase $message): self
    {
        return new self(false, false, 0, $message);
    }
}
