<?php

declare(strict_types=1);

/**
 * Nebula - snapshot and restore one category's product order and merchandiser rules, for
 * merchandiser-rules.spec.ts.
 *
 * Applying a rule rewrites the category's real positions, so saving the rules back to what they
 * were does not put the products back. The snapshot keeps both: every `product_id => position` in
 * `catalog_category_product`, and the category's raw rows in `nebula_merchandiser_rule` (null when
 * the Pro table is absent).
 *
 * Usage, from anywhere:
 *
 *   php tests/playwright/fixtures/merchandiser-snapshot.php snapshot <category_id>   (prints JSON)
 *   php tests/playwright/fixtures/merchandiser-snapshot.php restore <category_id> <snapshot.json>
 *
 * Restore writes the rules first and the positions last, through the merchandiser's own Writer,
 * so the storefront index is invalidated the same way an admin save would.
 */

require (require __DIR__ . '/magento-root.php');

use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;
use Nebula\Merchandiser\Model\Assignment\Reader;
use Nebula\Merchandiser\Model\Assignment\Writer;

[, $mode, $categoryId] = $argv + [null, '', '0'];
$categoryId = (int) $categoryId;
if (!in_array($mode, ['snapshot', 'restore'], true) || $categoryId <= 0) {
    fwrite(STDERR, "usage: merchandiser-snapshot.php snapshot|restore <category_id> [snapshot.json]\n");
    exit(2);
}

$bootstrap = Bootstrap::create(BP, $_SERVER);
$om = $bootstrap->getObjectManager();
$om->get(State::class)->setAreaCode('crontab');

$resource = $om->get(ResourceConnection::class);
$connection = $resource->getConnection();
$ruleTable = $resource->getTableName('nebula_merchandiser_rule');
$hasRules = $connection->isTableExists($ruleTable);

if ($mode === 'snapshot') {
    $rules = null;
    if ($hasRules) {
        $rules = $connection->fetchAll(
            $connection->select()->from($ruleTable)->where('category_id = ?', $categoryId)
        );
    }
    echo json_encode([
        'positions' => (object) $om->get(Reader::class)->positions($categoryId),
        'rules' => $rules,
    ]), "\n";
    exit(0);
}

$snapshot = json_decode((string) file_get_contents((string) ($argv[3] ?? '')), true);
if (!is_array($snapshot) || !isset($snapshot['positions'])) {
    fwrite(STDERR, "restore needs the JSON a snapshot run printed\n");
    exit(2);
}

if ($hasRules && is_array($snapshot['rules'])) {
    $connection->beginTransaction();
    try {
        $connection->delete($ruleTable, ['category_id = ?' => $categoryId]);
        if ($snapshot['rules'] !== []) {
            $connection->insertMultiple($ruleTable, $snapshot['rules']);
        }
        $connection->commit();
    } catch (\Throwable $e) {
        $connection->rollBack();
        throw $e;
    }
}

$result = $om->get(Writer::class)->apply($categoryId, ['moved' => $snapshot['positions']]);
echo json_encode($result), "\n";
