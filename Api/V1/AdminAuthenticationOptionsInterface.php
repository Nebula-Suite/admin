<?php

declare(strict_types=1);

namespace Nebula\Passkey\Api\V1;

use Magento\Framework\Exception\LocalizedException;

interface AdminAuthenticationOptionsInterface
{
    /**
     * Generate WebAuthn PublicKeyCredentialRequestOptions for the given username.
     * Returns a JSON string containing the options and a challenge token.
     *
     * @throws LocalizedException
     */
    public function generate(?string $username = null): string;
}
