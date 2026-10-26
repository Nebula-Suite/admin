<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Test\Unit\Model\Variables;

use PHPUnit\Framework\TestCase;
use Nebula\EmailTemplateEditor\Model\Variables\TemplateVariableCatalog;

class TemplateVariableCatalogTest extends TestCase
{
    private TemplateVariableCatalog $catalog;

    protected function setUp(): void
    {
        $this->catalog = new TemplateVariableCatalog();
    }

    /** @return array<string, array{code: string, label: string, group: string}> keyed by code */
    private function byCode(string $json): array
    {
        $out = [];
        foreach ($this->catalog->parse($json) as $entry) {
            $out[$entry['code']] = $entry;
        }

        return $out;
    }

    public function testNullOrEmptyOrMalformedJsonYieldsEmptyArray(): void
    {
        self::assertSame([], $this->catalog->parse(null));
        self::assertSame([], $this->catalog->parse(''));
        self::assertSame([], $this->catalog->parse('{not valid json'));
        self::assertSame([], $this->catalog->parse('"a string, not an object"'));
    }

    public function testKeepsPlainVarDirectives(): void
    {
        $entries = $this->byCode(json_encode([
            'var order.increment_id' => 'Order Id',
        ]));

        self::assertArrayHasKey('order.increment_id', $entries);
        self::assertSame('Order Id', $entries['order.increment_id']['label']);
    }

    public function testStripsFilterSuffixKeepingBareCode(): void
    {
        $entries = $this->byCode(json_encode([
            'var formattedBillingAddress|raw' => 'Billing Address',
            'var x|escape' => 'X',
            'var y|nl2br' => 'Y',
        ]));

        self::assertArrayHasKey('formattedBillingAddress', $entries);
        self::assertArrayHasKey('x', $entries);
        self::assertArrayHasKey('y', $entries);
        self::assertArrayNotHasKey('formattedBillingAddress|raw', $entries);
    }

    public function testKeepsMethodCallAndThisScopedCodes(): void
    {
        // Unlike SampleDataProvider, method-call / this.* codes are KEPT — the
        // conditional `when` field accepts method-call expressions as conditions.
        $entries = $this->byCode(json_encode([
            'var this.getUrl(\'customer/account\')' => 'Account URL',
            'var store.getFrontendName()' => 'Store name',
            'var order.getIsNotVirtual()' => 'Is not virtual',
        ]));

        self::assertArrayHasKey('this.getUrl(\'customer/account\')', $entries);
        self::assertArrayHasKey('store.getFrontendName()', $entries);
        self::assertArrayHasKey('order.getIsNotVirtual()', $entries);
    }

    public function testDropsLayoutAndBlockDirectives(): void
    {
        $entries = $this->byCode(json_encode([
            'layout handle="sales_email_order_items"' => 'Order items',
            'block class="Foo\\Bar"' => 'A block',
            'var order.increment_id' => 'Order Id',
        ]));

        self::assertArrayNotHasKey('layout handle="sales_email_order_items"', $entries);
        self::assertCount(1, $entries);
        self::assertArrayHasKey('order.increment_id', $entries);
    }

    public function testGroupHeuristicByFirstPathSegment(): void
    {
        $entries = $this->byCode(json_encode([
            'var order.increment_id' => 'A',
            'var order_data.is_not_virtual' => 'B',
            'var customer.name' => 'C',
            'var store_email' => 'D',
            'var store.getFrontendName()' => 'E',
            'var invoice.increment_id' => 'F',
            'var shipment.increment_id' => 'G',
            'var creditmemo.increment_id' => 'H',
            'var some_custom_var' => 'I',
            'var this.getUrl()' => 'J',
        ]));

        self::assertSame('Order', $entries['order.increment_id']['group']);
        self::assertSame('Order', $entries['order_data.is_not_virtual']['group']);
        self::assertSame('Customer', $entries['customer.name']['group']);
        self::assertSame('Store', $entries['store_email']['group']);
        self::assertSame('Store', $entries['store.getFrontendName()']['group']);
        self::assertSame('Invoice', $entries['invoice.increment_id']['group']);
        self::assertSame('Shipment', $entries['shipment.increment_id']['group']);
        self::assertSame('Credit Memo', $entries['creditmemo.increment_id']['group']);
        self::assertSame('Template', $entries['some_custom_var']['group']);
        self::assertSame('Template', $entries['this.getUrl()']['group']);
    }

    public function testLabelFallsBackToCodeWhenLabelNotAUsableString(): void
    {
        $entries = $this->byCode(json_encode([
            'var order.grand_total' => null,
            'var order.subtotal' => '',
            'var order.tax' => 42,
        ]));

        self::assertSame('order.grand_total', $entries['order.grand_total']['label']);
        self::assertSame('order.subtotal', $entries['order.subtotal']['label']);
        self::assertSame('order.tax', $entries['order.tax']['label']);
    }

    public function testDedupesByCodeLastLabelWins(): void
    {
        // Same code via a raw and an unfiltered directive: one entry only.
        $entries = $this->catalog->parse(json_encode([
            'var x|raw' => 'First',
            'var x' => 'Second',
        ]));

        self::assertCount(1, $entries);
        self::assertSame('x', $entries[0]['code']);
        self::assertSame('Second', $entries[0]['label']);
    }

    public function testEveryEntryHasCodeLabelGroup(): void
    {
        foreach ($this->catalog->parse(json_encode(['var order.increment_id' => 'Order Id'])) as $entry) {
            self::assertArrayHasKey('code', $entry);
            self::assertArrayHasKey('label', $entry);
            self::assertArrayHasKey('group', $entry);
            self::assertNotSame('', $entry['code']);
            self::assertNotSame('', $entry['label']);
            self::assertNotSame('', $entry['group']);
        }
    }

    public function testMergeCollisionKeepsBaselineGroupButTakesDeclaredLabel(): void
    {
        $merged = $this->catalog->merge(
            [['code' => 'x', 'label' => 'Base X', 'group' => 'store']],
            [['code' => 'x', 'label' => 'Decl X', 'group' => 'ignored']],
        );

        self::assertCount(1, $merged);
        self::assertSame('x', $merged[0]['code']);
        self::assertSame('Decl X', $merged[0]['label']);
        self::assertSame('store', $merged[0]['group']);
    }

    public function testMergeAppendsDeclaredCodesNotInBaselineAfterBaseline(): void
    {
        $merged = $this->catalog->merge(
            [['code' => 'a', 'label' => 'A', 'group' => 'Store']],
            [['code' => 'b', 'label' => 'B', 'group' => 'Template']],
        );

        self::assertSame(['a', 'b'], array_column($merged, 'code'));
        self::assertSame('B', $merged[1]['label']);
        self::assertSame('Template', $merged[1]['group']);
    }

    public function testMergePreservesBaselineOrderThenAppendsDeclared(): void
    {
        $merged = $this->catalog->merge(
            [
                ['code' => 'a', 'label' => 'A', 'group' => 'Store'],
                ['code' => 'b', 'label' => 'B', 'group' => 'Store'],
                ['code' => 'c', 'label' => 'C', 'group' => 'Store'],
            ],
            [
                ['code' => 'b', 'label' => 'B declared', 'group' => 'ignored'],
                ['code' => 'd', 'label' => 'D', 'group' => 'Template'],
                ['code' => 'e', 'label' => 'E', 'group' => 'Template'],
            ],
        );

        // Baseline order kept (a, b, c), then the new declared codes (d, e) in
        // their own order; the colliding `b` stays in its baseline position.
        self::assertSame(['a', 'b', 'c', 'd', 'e'], array_column($merged, 'code'));
        // The collision on `b` still took the declared label / kept baseline group.
        self::assertSame('B declared', $merged[1]['label']);
        self::assertSame('Store', $merged[1]['group']);
    }

    public function testMergeEdgeCasesEmptyInputs(): void
    {
        $baseline = [['code' => 'a', 'label' => 'A', 'group' => 'Store']];
        $declared = [['code' => 'b', 'label' => 'B', 'group' => 'Template']];

        // Empty declared → baseline unchanged.
        self::assertSame($baseline, $this->catalog->merge($baseline, []));
        // Empty baseline → declared returned.
        self::assertSame($declared, $this->catalog->merge([], $declared));
        // Both empty → [].
        self::assertSame([], $this->catalog->merge([], []));
    }
}
