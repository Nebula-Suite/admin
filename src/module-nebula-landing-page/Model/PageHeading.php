<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Model;

use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;

/**
 * The heading shoppers see. The title is the admin's internal name and only stands in for a page
 * saved before the two were separate, or saved with the heading left empty.
 */
class PageHeading
{
    public function for(LandingPageInterface $page): string
    {
        $heading = trim((string) $page->getHeading());

        return $heading !== '' ? $heading : trim((string) $page->getTitle());
    }
}
