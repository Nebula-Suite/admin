<?php

declare(strict_types=1);

namespace Nebula\CrudFixture\Api\V1\Data;

use Magento\Framework\Api\SearchResultsInterface;

interface CmsBlockSearchResultsInterface extends SearchResultsInterface
{
    /**
     * @return CmsBlockInterface[]
     */
    public function getItems();

    /**
     * @param CmsBlockInterface[] $items
     * @return $this
     */
    public function setItems(array $items);
}
