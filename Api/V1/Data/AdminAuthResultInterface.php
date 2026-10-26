<?php

declare(strict_types=1);

namespace Nebula\Passkey\Api\V1\Data;

interface AdminAuthResultInterface
{
    public function getAdminUserId(): int;

    public function getUsername(): string;

    /**
     * Whether the authenticator performed user verification for this assertion.
     *
     * A biometric, a PIN or a screen unlock, as against merely confirming somebody was present.
     * The caller needs it because that is the difference between one factor and two, and therefore
     * decides whether this sign-in may satisfy the install's two-factor requirement.
     */
    public function wasUserVerified(): bool;
}
