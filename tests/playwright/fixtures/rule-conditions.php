<?php

declare(strict_types=1);

/**
 * Nebula - price rules with every kind of condition group, for rule-editor.spec.ts.
 *
 * Usage, from anywhere:
 *
 *   php tests/playwright/fixtures/rule-conditions.php create cart|catalog full|empty   (prints JSON)
 *   php tests/playwright/fixtures/rule-conditions.php read cart|catalog <rule_id>      (prints JSON)
 *   php tests/playwright/fixtures/rule-conditions.php delete cart|catalog <rule_id>
 *
 * The editor cannot build every group Magento has (found, not found, subselection), so the trees go
 * in through the rule model, which stores them as an import or another admin does. The rules are
 * inactive.
 */

require (require __DIR__ . '/magento-root.php');

use Magento\CatalogRule\Model\Rule as CatalogRule;
use Magento\CatalogRule\Model\Rule\Condition\Combine as CatalogCombine;
use Magento\CatalogRule\Model\Rule\Condition\Product as CatalogProduct;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\State;
use Magento\SalesRule\Model\Rule as CartRule;
use Magento\SalesRule\Model\Rule\Condition\Address;
use Magento\SalesRule\Model\Rule\Condition\Combine as CartCombine;
use Magento\SalesRule\Model\Rule\Condition\Product as CartProduct;
use Magento\SalesRule\Model\Rule\Condition\Product\Combine as ItemCombine;
use Magento\SalesRule\Model\Rule\Condition\Product\Found;
use Magento\SalesRule\Model\Rule\Condition\Product\Subselect;
use Magento\Store\Model\StoreManagerInterface;

[, $mode, $kind, $argument] = $argv + [null, '', '', ''];
if (!in_array($mode, ['create', 'read', 'delete'], true) || !in_array($kind, ['cart', 'catalog'], true)) {
    fwrite(STDERR, "usage: rule-conditions.php create|read|delete cart|catalog full|empty|<rule_id>\n");
    exit(2);
}

$bootstrap = Bootstrap::create(BP, $_SERVER);
$om = $bootstrap->getObjectManager();
$om->get(State::class)->setAreaCode('crontab');

$rule = $om->create($kind === 'cart' ? CartRule::class : CatalogRule::class);

/**
 * @param array<int, array<string, mixed>> $conditions
 * @param array<string, mixed> $settings
 * @return array<string, mixed>
 */
$group = static fn (string $type, string $aggregator, string $value, array $conditions, array $settings = []): array =>
    ['type' => $type, 'aggregator' => $aggregator, 'value' => $value, 'conditions' => $conditions] + $settings;

/**
 * @param string|string[] $value
 * @param array<string, mixed> $settings
 * @return array<string, mixed>
 */
$condition = static fn (string $type, string $attribute, string $operator, $value, array $settings = []): array =>
    ['type' => $type, 'attribute' => $attribute, 'operator' => $operator, 'value' => $value] + $settings;

$trees = [
    'cart' => [
        'conditions' => $group(CartCombine::class, 'any', '0', [
            $condition(Address::class, 'base_subtotal', '>=', '100'),
            $group(CartCombine::class, 'all', '0', [
                $condition(Address::class, 'country_id', '==', 'NL'),
                $group(CartCombine::class, 'any', '1', [$condition(Address::class, 'weight', '>', '2')]),
            ]),
            $group(CartCombine::class, 'any', '0', []),
            $group(Found::class, 'any', '0', [$condition(CartProduct::class, 'sku', '()', 'one,two')]),
            $group(Found::class, 'all', '1', [
                $condition(CartProduct::class, 'category_ids', '()', ['2', '3']),
                $condition(CartProduct::class, 'quote_item_qty', '>', '4', ['attribute_scope' => 'parent']),
            ]),
            $group(Found::class, 'all', '0', []),
            $group(Subselect::class, 'any', '5', [
                $condition(CartProduct::class, 'category_ids', '!=', '2', ['attribute_scope' => 'children']),
            ], ['attribute' => 'base_row_total', 'operator' => '>=']),
            $group(Subselect::class, 'all', '3', [], ['attribute' => 'qty', 'operator' => '!=']),
        ]),
        'actions' => $group(ItemCombine::class, 'any', '0', [
            $condition(CartProduct::class, 'quote_item_qty', '>=', '2', ['attribute_scope' => 'parent']),
            $condition(CartProduct::class, 'category_ids', '()', '2,3', ['attribute_scope' => 'children']),
            $group(ItemCombine::class, 'all', '0', [$condition(CartProduct::class, 'quote_item_price', '<', '9.5')]),
            $group(ItemCombine::class, 'all', '0', []),
        ]),
    ],
    'catalog' => [
        'conditions' => $group(CatalogCombine::class, 'any', '0', [
            $condition(CatalogProduct::class, 'category_ids', '()', ['2', '3']),
            $condition(CatalogProduct::class, 'category_ids', '!()', '4,5'),
            $condition(CatalogProduct::class, 'sku', '{}', 'one'),
            $condition(CatalogProduct::class, 'price', '>', '10'),
            $group(CatalogCombine::class, 'all', '0', [
                $condition(CatalogProduct::class, 'attribute_set_id', '!=', '4'),
                $group(CatalogCombine::class, 'any', '0', []),
            ]),
        ]),
    ],
];

/**
 * @return array<string, mixed>
 */
$stored = static function (int $ruleId) use ($rule, $kind): array {
    $connection = $rule->getResource()->getConnection();
    $columns = $kind === 'cart' ? ['conditions_serialized', 'actions_serialized'] : ['conditions_serialized'];
    $row = $connection->fetchRow(
        $connection->select()->from($rule->getResource()->getMainTable(), $columns)->where('rule_id = ?', $ruleId)
    );

    return array_map(static fn (string $json): mixed => json_decode($json, true, 512, JSON_THROW_ON_ERROR), $row);
};

if ($mode === 'create') {
    $rule->setData([
        'name' => 'pw-rule-conditions-' . $argument . '-' . time(),
        'is_active' => 0,
        'website_ids' => [(int) $om->get(StoreManagerInterface::class)->getDefaultStoreView()->getWebsiteId()],
        'customer_group_ids' => [1],
        'simple_action' => 'by_percent',
        'discount_amount' => 10,
        'coupon_type' => CartRule::COUPON_TYPE_NO_COUPON,
    ]);
    if ($argument === 'full') {
        $rule->getConditions()->loadArray($trees[$kind]['conditions']);
        if ($kind === 'cart') {
            $rule->getActions()->loadArray($trees[$kind]['actions']);
        }
    }
    $rule->save();
    echo json_encode(['id' => (int) $rule->getId(), 'stored' => $stored((int) $rule->getId())], JSON_THROW_ON_ERROR), "\n";
    exit(0);
}

if ($mode === 'read') {
    echo json_encode($stored((int) $argument), JSON_THROW_ON_ERROR), "\n";
    exit(0);
}

$rule->load((int) $argument);
if ($rule->getId()) {
    $rule->delete();
}
