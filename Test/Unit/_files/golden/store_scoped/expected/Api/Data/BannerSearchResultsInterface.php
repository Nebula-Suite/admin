<?php

declare(strict_types=1);

namespace Vendor\Module\Api\Data;

use Magento\Framework\Api\SearchResultsInterface;

interface BannerSearchResultsInterface extends SearchResultsInterface
{
    /**
     * @return BannerInterface[]
     */
    public function getItems();

    /**
     * @param BannerInterface[] $items
     * @return $this
     */
    public function setItems(array $items);
}
