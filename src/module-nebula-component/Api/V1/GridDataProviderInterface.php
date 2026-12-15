<?php

declare(strict_types=1);

namespace Nebula\Component\Api\V1;

/** Data provider for grid listings. getData() must return {items: array[], totalCount: int}. */
interface GridDataProviderInterface extends DataProviderInterface
{
}
