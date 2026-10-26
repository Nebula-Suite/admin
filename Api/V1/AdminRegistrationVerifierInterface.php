<?php

declare(strict_types=1);

namespace Nebula\Passkey\Api\V1;

use Magento\Framework\Exception\LocalizedException;
use Nebula\Passkey\Api\V1\Data\AdminCredentialInterface;

interface AdminRegistrationVerifierInterface
{
    /**
     * Verify a WebAuthn attestation response and persist the new credential.
     *
     * @throws LocalizedException
     */
    public function verify(
        int $adminUserId,
        string $challengeToken,
        string $attestationResponseJson,
        ?string $friendlyName = null
    ): AdminCredentialInterface;
}
