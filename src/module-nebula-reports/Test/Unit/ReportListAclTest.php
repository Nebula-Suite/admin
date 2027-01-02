<?php

declare(strict_types=1);

namespace Nebula\Reports\Test\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A report list must ask for the right its page asks for; another right that
 * exists leaves a role with the page but no list.
 */
final class ReportListAclTest extends TestCase
{
    #[DataProvider('lists')]
    public function testListAsksForTheRightOfItsPage(string $grid, string $right): void
    {
        $file = dirname(__DIR__, 2) . '/view/adminhtml/grid/' . $grid . '.json';

        $this->assertSame($right, json_decode((string) file_get_contents($file), true)['acl']);
    }

    public static function lists(): iterable
    {
        $rights = [
            'report_sales_bestsellers' => 'Magento_Reports::bestsellers',
            'report_sales_coupons' => 'Magento_Reports::coupons',
            'report_sales_invoiced' => 'Magento_Reports::invoiced',
            'report_sales_refunded' => 'Magento_Reports::refunded',
            'report_sales_shipping' => 'Magento_Reports::shipping',
            'report_sales_tax' => 'Magento_Reports::tax',
            'report_customer_accounts' => 'Magento_Reports::accounts',
            'report_customer_totals' => 'Magento_Reports::totals',
            'search_term_report' => 'Magento_Reports::report_search',
            'paypal_settlement_report' => 'Magento_Paypal::paypal_settlement_reports_view',
            'refresh_statistics' => 'Magento_Reports::statistics_refresh',
        ];
        foreach ($rights as $grid => $right) {
            yield $grid => [$grid, $right];
        }
    }
}
