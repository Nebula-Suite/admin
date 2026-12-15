<?php

declare(strict_types=1);

namespace Nebula\Reports\Block\Adminhtml\Sales;

use Magento\Backend\Block\Template;
use Nebula\Core\Block\StandsDownGridContainer;
use Nebula\Grid\Block\Grid as NebulaGrid;

/**
 * Drop-in replacement for the stock Sales\Tax report container block.
 *
 * The parent Container's `_prepareLayout()` still creates the legacy grid
 * + filter-form child blocks so the controller's
 * `$layout->getBlock('adminhtml_sales_tax.grid')` setter chain in
 * `_initReportAction(...)` keeps resolving. We override `_toHtml()` to
 * emit a Nebula grid + filter bar instead of the legacy markup.
 */
class Tax extends \Magento\Reports\Block\Adminhtml\Sales\Tax
{
    use StandsDownGridContainer;

    private const NEBULA_GRID_ID  = 'report_sales_tax';
    private const FILTER_TEMPLATE = 'Nebula_Reports::snippet/sales_report_filter.phtml';

    protected function _toHtml(): string
    {
        if (!$this->isNebulaRendering()) {
            return (string) parent::_toHtml();
        }

        $layout = $this->getLayout();

        $filterBar = $layout->createBlock(
            Template::class,
            'nebula.report_sales_tax.filter',
            ['data' => [
                'template'  => self::FILTER_TEMPLATE,
                'page_title'   => (string) __('Tax Report'),
                'page_summary' => (string) __('Order taxes grouped by tax rate. Refresh statistics under Reports → Statistics if the data feels stale.'),
            ]]
        );

        $grid = $layout->createBlock(
            NebulaGrid::class,
            'nebula.' . self::NEBULA_GRID_ID,
            ['data' => ['grid_id' => self::NEBULA_GRID_ID]]
        );

        return $filterBar->toHtml() . $grid->toHtml();
    }
}
