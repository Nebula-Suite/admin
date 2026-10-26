<?php

declare(strict_types=1);

namespace Nebula\Passkey\Cron;

use Psr\Log\LoggerInterface;
use Nebula\Passkey\Model\Challenge\Store as ChallengeStore;

/**
 * Drop expired WebAuthn challenges.
 *
 * `admin_passkey_challenge` gets a row for every login attempt and every registration attempt,
 * abandoned ones included, and a row is only removed when the matching ceremony completes.
 * `Store::cleanup()` existed from the start; nothing ever called it, so on any install with real
 * traffic the table only grew.
 */
class CleanChallenges
{
    public function __construct(
        private readonly ChallengeStore $challengeStore,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(): void
    {
        $removed = $this->challengeStore->cleanup();

        if ($removed > 0) {
            $this->logger->info(
                sprintf('Nebula Passkey: removed %d expired WebAuthn challenge(s).', $removed)
            );
        }
    }
}
