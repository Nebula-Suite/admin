<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Grid;

use Magento\Customer\Model\ResourceModel\Customer\Collection;
use Magento\Framework\App\ResourceConnection;
use Nebula\Theme\Api\V1\CustomerGridExtensionInterface;

/**
 * Passkey and two-step columns on the admin customer grid.
 *
 * WHY FILTERABLE AND NOT JUST VISIBLE
 *
 * "Show me every customer with two-step verification on" is the question somebody asks when a
 * customer says they cannot sign in, and a column you can only read does not answer it on a store
 * with more than a page of customers. Filtering has to happen in the query, which is why the free
 * package grew `CustomerGridExtensionInterface` rather than this being a post-processing plugin.
 *
 * TWO SUBQUERIES, NOT TWO JOINS
 *
 * A LEFT JOIN to a table with several rows per customer multiplies the customer rows, which then
 * has to be undone with GROUP BY, which breaks the collection's own counting. Correlated subqueries
 * in the SELECT keep one row per customer and cost one indexed lookup each; both tables index
 * `customer_id`.
 *
 * TWO-STEP IS "CONFIRMED", NOT "HAS A ROW"
 *
 * A row with a null `confirmed_at` is an enrolment somebody started and abandoned. It protects
 * nothing, and reporting it as "on" would send support chasing a second factor the customer does
 * not have.
 */
class CustomerSecurityColumns implements CustomerGridExtensionInterface
{
    public const PASSKEY_COUNT = 'nebula_passkey_count';
    public const TWO_STEP = 'nebula_two_step';

    public function __construct(
        private readonly ResourceConnection $resourceConnection
    ) {
    }

    public function extend(Collection $collection): void
    {
        $collection->getSelect()->columns([
            self::PASSKEY_COUNT => new \Zend_Db_Expr('(' . $this->passkeyCountSql() . ')'),
            self::TWO_STEP => new \Zend_Db_Expr('(' . $this->twoStepSql() . ')'),
        ]);
    }

    public function handlesFilter(string $field): bool
    {
        return in_array($field, [self::PASSKEY_COUNT, self::TWO_STEP], true);
    }

    public function applyFilter(Collection $collection, string $field, mixed $value): void
    {
        // Filtered with the subquery repeated rather than by its alias. MySQL does not allow a
        // SELECT alias in a WHERE clause, and moving this to HAVING would change how it interacts
        // with the collection's own count query.
        $sql = $field === self::PASSKEY_COUNT ? $this->passkeyCountSql() : $this->twoStepSql();

        // Yes/no, not a number. "Has any" and "has none" are the two questions worth asking; a
        // customer with three passkeys rather than two is not something anybody searches for.
        $wanted = in_array((string) $value, ['1', 'yes', 'true'], true);

        $collection->getSelect()->where(
            $wanted ? "($sql) > 0" : "($sql) = 0"
        );
    }

    private function passkeyCountSql(): string
    {
        $table = $this->resourceConnection->getTableName('customer_passkey_credential');

        return "SELECT COUNT(*) FROM {$table} WHERE {$table}.customer_id = e.entity_id";
    }

    /**
     * 1 when a second factor is actually in force, 0 otherwise.
     */
    private function twoStepSql(): string
    {
        $table = $this->resourceConnection->getTableName('customer_totp_secret');

        return "SELECT COUNT(*) FROM {$table} "
            . "WHERE {$table}.customer_id = e.entity_id AND {$table}.confirmed_at IS NOT NULL";
    }
}
