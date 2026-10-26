<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Api\V1\Data;

use Magento\Framework\Api\SearchResultsInterface;

interface LandingPageSearchResultsInterface extends SearchResultsInterface
{
    /**
     * @return \Nebula\LandingPage\Api\V1\Data\LandingPageInterface[]
     */
    public function getItems();

    /**
     * @param \Nebula\LandingPage\Api\V1\Data\LandingPageInterface[] $items
     * @return $this
     */
    public function setItems(array $items);
}
