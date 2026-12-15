<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Enrolment;

use Magento\Framework\App\ResourceConnection;

/**
 * When a customer's enrolment grace period started.
 *
 * One row per customer, written the first time enforcement applies to them and never moved after.
 * Switching enforcement off and on again therefore does not hand out a fresh grace period; a
 * merchant who wants that clears the table.
 */
class GraceClock
{
    private const TABLE = 'customer_passkey_enrolment_grace';

    /**
     * @param \Magento\Framework\App\ResourceConnection $resource
     */
    public function __construct(
        private readonly ResourceConnection $resource
    ) {
    }

    /**
     * The start of this customer's grace period, starting it now if it never started.
     *
     * @param int $customerId
     * @param int $now Unix timestamp
     * @return int Unix timestamp
     */
    public function startedAt(int $customerId, int $now): int
    {
        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);

        $select = $connection->select()->from($table, ['started_at'])->where('customer_id = ?', $customerId);
        $startedAt = (int) $connection->fetchOne($select);
        if ($startedAt > 0) {
            return $startedAt;
        }

        // Two concurrent first requests can both get here. Updating only the key column on a
        // duplicate keeps whichever start was written first.
        $connection->insertOnDuplicate(
            $table,
            ['customer_id' => $customerId, 'started_at' => $now],
            ['customer_id']
        );

        return (int) $connection->fetchOne($select);
    }
}
