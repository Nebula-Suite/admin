<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Authentication;

use Nebula\Passkey\Api\V1\Data\AdminAuthResultInterface;

class AdminAuthResult implements AdminAuthResultInterface
{
    public function __construct(
        private readonly int $adminUserId,
        private readonly string $username,
        private readonly bool $userVerified = false
    ) {
    }

    public function getAdminUserId(): int
    {
        return $this->adminUserId;
    }

    public function getUsername(): string
    {
        return $this->username;
    }

    /**
     * Defaults to false, deliberately. A caller that forgets to pass it gets the answer that grants
     * nothing, rather than the one that waives a second factor.
     */
    public function wasUserVerified(): bool
    {
        return $this->userVerified;
    }
}
