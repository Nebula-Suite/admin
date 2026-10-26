<?php

declare(strict_types=1);

namespace Nebula\Passkey\Api\V1;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;

interface AdminRegistrationOptionsInterface
{
    /**
     * Generate WebAuthn PublicKeyCredentialCreationOptions for the given admin user.
     * Returns a JSON string containing the options and a challenge token.
     *
     * @throws NoSuchEntityException
     * @throws LocalizedException
     */
    public function generate(int $adminUserId): string;
}
