<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Challenge;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;

class Store
{
    private const TTL_SECONDS = 300; // 5 minutes

    public function __construct(
        private readonly ResourceConnection $resourceConnection
    ) {
    }

    public function save(string $challengeToken, string $challengeData): void
    {
        $connection = $this->resourceConnection->getConnection();
        $table = $this->resourceConnection->getTableName('admin_passkey_challenge');
        $expiresAt = date('Y-m-d H:i:s', time() + self::TTL_SECONDS);

        $connection->insertOnDuplicate(
            $table,
            [
                'challenge_token' => $challengeToken,
                'challenge_data' => $challengeData,
                'expires_at' => $expiresAt,
            ]
        );
    }

    /**
     * Fetch and immediately delete a challenge.
     *
     * Single use is the property this method exists to provide, and it has to survive two requests
     * arriving at once. It used to SELECT the row, then DELETE it, then return: two concurrent
     * callers both saw the row, both returned the same challenge, and both deletes succeeded. A
     * replayed assertion only has to arrive inside that window to be verified twice.
     *
     * The DELETE is now the claim. Exactly one caller can be the one whose statement affected a
     * row, so exactly one caller is handed the challenge and everyone else is told it is gone.
     * The SELECT before it reads the payload, and the expiry is asserted on the DELETE rather than
     * on the SELECT so that the check and the claim cannot disagree.
     *
     * @throws LocalizedException When the challenge is unknown, expired, or already consumed.
     */
    public function consume(string $challengeToken): string
    {
        $connection = $this->resourceConnection->getConnection();
        $table = $this->resourceConnection->getTableName('admin_passkey_challenge');
        $now = date('Y-m-d H:i:s');

        $select = $connection->select()
            ->from($table, ['challenge_data'])
            ->where('challenge_token = ?', $challengeToken)
            ->where('expires_at > ?', $now);

        // Cast here: fetchOne() answers false for no rows, and the payload is never legitimately
        // the empty string, so one comparison covers both.
        $challengeData = (string) $connection->fetchOne($select);

        $claimed = $connection->delete($table, [
            'challenge_token = ?' => $challengeToken,
            'expires_at > ?' => $now,
        ]);

        if ($challengeData === '' || $claimed !== 1) {
            throw new LocalizedException(__('Passkey challenge not found or has expired.'));
        }

        return $challengeData;
    }

    /**
     * Drop challenges past their expiry.
     *
     * Nothing called this until 2026-08-06, when `etc/crontab.xml` was added. A challenge row is
     * written on every login attempt and on every registration attempt, including the ones nobody
     * completes, so on an install with any traffic at all the table only ever grew.
     *
     * @return int Rows removed, so the cron job can say what it did.
     */
    public function cleanup(): int
    {
        $connection = $this->resourceConnection->getConnection();
        $table = $this->resourceConnection->getTableName('admin_passkey_challenge');

        return (int) $connection->delete($table, ['expires_at < ?' => date('Y-m-d H:i:s')]);
    }
}
