<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Model\Registry;

use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;

/**
 * The landing page being rendered on this request.
 *
 * A small typed holder rather than Magento's registry, so the view models take a dependency with
 * a shape instead of a string key that nothing checks.
 */
class CurrentPage
{
    private ?LandingPageInterface $page = null;

    public function set(LandingPageInterface $page): void
    {
        $this->page = $page;
    }

    public function get(): ?LandingPageInterface
    {
        return $this->page;
    }
}
