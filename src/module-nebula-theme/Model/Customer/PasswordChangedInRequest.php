<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Customer;

/**
 * The customer ids that chose their own password during this request.
 *
 * Shared (DI default), so it lives exactly as long as the request. Core's
 * account edit controller builds the customer it saves before the password
 * changes, then saves it after: that stale copy still carries the must-change
 * flag and would write it straight back. KeepMustChangePasswordCleared reads
 * this list to stop that, for these ids only.
 */
class PasswordChangedInRequest
{
    /**
     * @var array<int, true>
     */
    private array $customerIds = [];

    /**
     * @param int $customerId
     * @return void
     */
    public function add(int $customerId): void
    {
        if ($customerId > 0) {
            $this->customerIds[$customerId] = true;
        }
    }

    /**
     * @param int $customerId
     * @return bool
     */
    public function has(int $customerId): bool
    {
        return isset($this->customerIds[$customerId]);
    }

    /**
     * True once any password changed in this request. The account-edit post logs
     * the customer out right after, so their id is no longer there to ask by.
     *
     * @return bool
     */
    public function any(): bool
    {
        return $this->customerIds !== [];
    }
}
