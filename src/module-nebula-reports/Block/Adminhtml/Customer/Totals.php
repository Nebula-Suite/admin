<?php

declare(strict_types=1);

namespace Nebula\Reports\Block\Adminhtml\Customer;

use Magento\Backend\Block\Template;
use Nebula\Core\Block\StandsDownGridContainer;
use Nebula\Grid\Block\Grid as NebulaGrid;

class Totals extends \Magento\Reports\Block\Adminhtml\Customer\Totals
{
    use StandsDownGridContainer;

    private const NEBULA_GRID_ID  = 'report_customer_totals';
    private const FILTER_TEMPLATE = 'Nebula_Reports::snippet/sales_report_filter.phtml';

    protected function _toHtml(): string
    {
        if (!$this->isNebulaRendering()) {
            return (string) parent::_toHtml();
        }

        $layout = $this->getLayout();

        $filterBar = $layout->createBlock(
            Template::class,
            'nebula.report_customer_totals.filter',
            ['data' => [
                'template'     => self::FILTER_TEMPLATE,
                'page_title'   => (string) __('Customer Totals Report'),
                'page_summary' => (string) __('Customers ranked by lifetime order total within the selected date range.'),
                'hide_period'  => true,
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
