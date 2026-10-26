<?php

declare(strict_types=1);

namespace Vendor\Module\Api\Data;

use Magento\Framework\Api\SearchResultsInterface;

interface NoteSearchResultsInterface extends SearchResultsInterface
{
    /**
     * @return NoteInterface[]
     */
    public function getItems();

    /**
     * @param NoteInterface[] $items
     * @return $this
     */
    public function setItems(array $items);
}
