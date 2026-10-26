<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Api\V1\Data;

use Magento\Framework\Api\SearchResultsInterface;

interface LabelSearchResultsInterface extends SearchResultsInterface
{
    /**
     * @return \Nebula\ProductLabel\Api\V1\Data\LabelInterface[]
     */
    public function getItems();

    /**
     * @param \Nebula\ProductLabel\Api\V1\Data\LabelInterface[] $items
     * @return $this
     */
    public function setItems(array $items);
}
