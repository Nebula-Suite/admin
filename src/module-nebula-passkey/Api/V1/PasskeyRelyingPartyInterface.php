<?php

declare(strict_types=1);

namespace Nebula\Passkey\Api\V1;

use Magento\Framework\Exception\LocalizedException;

/**
 * The WebAuthn relying party a ceremony runs against.
 *
 * There is one per area, and they are not interchangeable. A credential is scoped to an rp id and
 * an assertion is validated against an origin, so an administrator's passkey on
 * `admin.example.com` and a customer's on `www.example.com` are different credentials in different
 * scopes even on installs where both happen to resolve to the same host.
 */
interface PasskeyRelyingPartyInterface
{
    /**
     * Host only: no scheme, no port, no path.
     *
     * @throws LocalizedException When no usable host can be determined, because running a ceremony
     *                            against a guessed rp id registers credentials nobody can assert
     *                            with.
     */
    public function getId(): string;

    /**
     * Human readable name the authenticator shows during registration.
     */
    public function getName(): string;
}
