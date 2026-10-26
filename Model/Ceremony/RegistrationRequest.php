<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Ceremony;

/**
 * Everything the registration ceremony needs to know about who is registering.
 *
 * A value object rather than six parameters, because the ceremony is shared between the admin and
 * the storefront and the two callers assemble these fields from completely different places. The
 * ceremony itself has no opinion about which.
 */
final class RegistrationRequest
{
    /**
     * @param string $userHandle Opaque, stable per subject, and never the primary key: it is sent
     *                           to the authenticator and stored there, so it must not leak an
     *                           enumerable identifier.
     * @param string[] $excludeCredentialIds Base64 credential IDs the subject already has, so a
     *                           conforming authenticator declines to enrol twice. A hint the
     *                           browser is asked to honour, not something the server relies on.
     */
    public function __construct(
        public readonly int $subjectId,
        public readonly string $username,
        public readonly string $displayName,
        public readonly string $userHandle,
        public readonly array $excludeCredentialIds = []
    ) {
    }
}
