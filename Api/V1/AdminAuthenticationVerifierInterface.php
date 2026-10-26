<?php

declare(strict_types=1);

namespace Nebula\Passkey\Api\V1;

use Magento\Framework\Exception\AuthenticationException;
use Magento\Framework\Exception\LocalizedException;
use Nebula\Passkey\Api\V1\Data\AdminAuthResultInterface;

interface AdminAuthenticationVerifierInterface
{
    /**
     * Verify a WebAuthn assertion response against the stored challenge.
     *
     * @throws AuthenticationException  When assertion is invalid or credential not found
     * @throws LocalizedException       On any other failure
     */
    public function verify(string $challengeToken, string $assertionResponseJson): AdminAuthResultInterface;
}
