<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Model;

use Magento\Framework\Api\SearchResults;
use Nebula\ProductLabel\Api\V1\Data\LabelSearchResultsInterface;

class LabelSearchResults extends SearchResults implements LabelSearchResultsInterface
{
}
