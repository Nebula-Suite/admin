<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Model\Totp;

/**
 * The same rule for an administrator, reading the admin's own flag in the admin's own scope.
 *
 * Inherited rather than copied, for the reason recorded on {@see AdminTotpSecretStorageTest}: what
 * has to hold here is not "something similar" but exactly what already holds for a customer. An
 * assertion that only proved PRESENCE gets nothing; an assertion with user verification gets the
 * factor waived, but only where the merchant left the flag on and only where there is a factor to
 * waive.
 *
 * Two settings rather than one, which the shipped config defaults already established: a merchant
 * who wants administrators held to a stricter rule than shoppers has to be able to say so.
 *
 * The scope differs and it is not arbitrary. The storefront flag is per store view because a
 * multi-store merchant may run different policies per brand. There is one admin, so its flag is a
 * single install-wide value, and reading it in store scope would be a lie about what can be
 * configured. The parent's stub honours the scope argument, so a binding that read the right path
 * in the wrong scope fails here rather than passing quietly.
 */
class AdminPasskeySatisfiesTotpTest extends PasskeySatisfiesTotpTest
{
    protected function configPath(): string
    {
        return 'nebula_passkey/general/passkey_satisfies_2fa';
    }

    protected function configScope(): string
    {
        return 'default';
    }
}
