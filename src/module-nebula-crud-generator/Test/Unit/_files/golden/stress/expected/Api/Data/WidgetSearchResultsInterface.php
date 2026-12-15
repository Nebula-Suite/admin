<?php

declare(strict_types=1);

namespace Vendor\Module\Api\Data;

use Magento\Framework\Api\SearchResultsInterface;

interface WidgetSearchResultsInterface extends SearchResultsInterface
{
    /**
     * @return WidgetInterface[]
     */
    public function getItems();

    /**
     * @param WidgetInterface[] $items
     * @return $this
     */
    public function setItems(array $items);
}
