<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Model;

use Magento\Framework\Api\SearchResults;
use Nebula\LandingPage\Api\V1\Data\LandingPageSearchResultsInterface;

class LandingPageSearchResults extends SearchResults implements LandingPageSearchResultsInterface
{
}
