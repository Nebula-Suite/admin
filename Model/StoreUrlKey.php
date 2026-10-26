<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Model;

use Magento\Framework\Model\AbstractModel;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;

/**
 * The URL key a page answers to in one store view.
 *
 * Every storefront URL and every rewrite goes through for(), never through getUrlKey() directly,
 * so a URL key per store view in the form later only has to post it; fill() keeps it.
 */
class StoreUrlKey
{
    public function __construct(private readonly TargetStoreIds $targetStoreIds)
    {
    }

    /**
     * The store view's own key, or the page's default key when the view has none, such as a view
     * created after the page was saved.
     */
    public function for(LandingPageInterface $page, int $storeId): string
    {
        $key = $page->storeUrlKeyMap()[$storeId] ?? '';

        return $key !== '' ? $key : (string) $page->getUrlKey();
    }

    /**
     * Give every store view the page targets a key: its own when it has one, the default otherwise.
     *
     * A view still carrying the key the page was loaded with only followed the default, so it moves
     * with a changed url_key; a script that renames the page cannot leave those views routing the
     * old one. Views the page no longer targets lose their row.
     */
    public function fill(LandingPageInterface $page): void
    {
        $urlKey = (string) $page->getUrlKey();
        $keys = [];

        if ($urlKey !== '') {
            $current = $page->storeUrlKeyMap();
            $previousDefault = $page instanceof AbstractModel
                ? (string) $page->getOrigData(LandingPageInterface::URL_KEY)
                : '';

            foreach ($this->targetStoreIds->for($page) as $storeId) {
                $own = $current[$storeId] ?? '';
                $keys[$storeId] = $own !== '' && $own !== $previousDefault ? $own : $urlKey;
            }
        }

        $page->replaceStoreUrlKeyMap($keys);
    }
}
