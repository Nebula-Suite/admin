<?php

declare(strict_types=1);

namespace Nebula\Core\Setup;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Setup\InstallSchemaInterface;
use Magento\Framework\Setup\ModuleContextInterface;
use Magento\Framework\Setup\SchemaSetupInterface;

/**
 * Refuses setup:upgrade while a table from the pre-1.0 namespace still holds rows.
 *
 * An upgrade run before `dev-tools/migrate-namespace.php` creates the renamed tables empty and leaves the
 * data in the old ones, where nothing reads it: landing pages vanish without an error. Recurring setup runs
 * after the schema step, so the empty tables already exist when this throws; the migration script drops an
 * empty new table in that case, so running it and upgrading again is the whole repair.
 */
class Recurring implements InstallSchemaInterface
{
    /**
     * The old names in `dev-tools/namespace-migration.json`, which is not shipped with this module.
     * `RecurringTest` fails when the two lists disagree.
     */
    public const OLD_TABLES = [
        'qoliber_multiblog_instance', 'qoliber_multiblog_instance_store', 'qoliber_multiblog_category',
        'qoliber_multiblog_category_store', 'qoliber_multiblog_post', 'qoliber_multiblog_post_view_log',
        'qoliber_multiblog_post_store', 'qoliber_multiblog_post_category', 'qoliber_multiblog_post_product',
        'qoliber_multiblog_post_related', 'qoliber_multiblog_tag', 'qoliber_multiblog_post_tag',
        'qoliber_multiblog_author', 'qoliber_multiblog_comment', 'qoliber_multiblog_post_liveview',
        'qoliber_multiblog_post_liveview_version_history', 'qoliber_multiblog_post_liveview_tailwindcss',
        'qoliber_multiblog_instance_liveview', 'qoliber_multiblog_instance_liveview_version_history',
        'qoliber_multiblog_instance_liveview_tailwindcss', 'qoliber_multiblog_category_liveview',
        'qoliber_multiblog_category_liveview_version_history', 'qoliber_multiblog_category_liveview_tailwindcss',
        'qoliber_multiblog_author_liveview', 'qoliber_multiblog_author_liveview_version_history',
        'qoliber_multiblog_author_liveview_tailwindcss', 'qoliber_multiblog_import_job',
        'qoliber_nebula_landing_page', 'qoliber_nebula_landing_page_store', 'qoliber_nebula_landing_page_hub',
    ];

    /**
     * @param SchemaSetupInterface $setup
     * @param ModuleContextInterface $context
     * @return void
     * @throws LocalizedException when an old table still holds rows
     */
    public function install(SchemaSetupInterface $setup, ModuleContextInterface $context): void
    {
        $connection = $setup->getConnection();
        $stranded = [];
        foreach (self::OLD_TABLES as $name) {
            $table = $setup->getTable($name);
            if (!$connection->isTableExists($table)) {
                continue;
            }
            if ($connection->fetchOne($connection->select()->from($table, [new \Zend_Db_Expr('1')])->limit(1))) {
                $stranded[] = $table;
            }
        }
        if ($stranded === []) {
            return;
        }

        throw new LocalizedException(__(
            'Nebula: %1 still hold data under the names used before Nebula 1.0, and the new tables Nebula reads'
            . ' do not have it. Back up the database, run'
            . ' "php <Nebula-Admin>/dev-tools/migrate-namespace.php --root=<magento root> --apply",'
            . ' then run setup:upgrade again. See docs/developer/getting-started/namespace-migration.md.',
            implode(', ', $stranded)
        ));
    }
}
