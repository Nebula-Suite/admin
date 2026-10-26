<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel;

use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Review\Model\ResourceModel\Rating\Option\CollectionFactory as OptionCollectionFactory;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * The two parts of the rating form that are not a fixed field list.
 *
 * Per-store titles: one text input per store view, posting as
 * `rating_codes[<storeId>]`. The number of inputs depends on the store setup,
 * which is why this cannot be a JSON field list.
 *
 * Star options: a rating is five options (1..5) carried as `option_title[...]`.
 * Core renders them as hidden inputs and so does the snippet, because nothing in
 * the admin edits them: they exist so the save controller can create the option
 * rows on a new rating and leave them alone on an edit. The keys differ between
 * the two cases (`add_1..add_5` versus the real option ids), and the save
 * controller tells them apart with a regex on the key, so getting this wrong
 * duplicates a rating's options rather than updating them.
 */
class RatingStoreTitles implements ArgumentInterface
{
    public function __construct(
        private readonly StoreManagerInterface $storeManager,
        private readonly OptionCollectionFactory $optionCollectionFactory
    ) {
    }

    /**
     * Whether per-store titles are worth showing at all.
     */
    public function isSingleStoreMode(): bool
    {
        return $this->storeManager->isSingleStoreMode();
    }

    /**
     * @return array<int, StoreInterface>
     */
    public function getStores(): array
    {
        $stores = [];

        foreach ($this->storeManager->getStores() as $store) {
            $stores[(int) $store->getId()] = $store;
        }

        return $stores;
    }

    /**
     * The `option_title[...]` inputs for this rating: key => value.
     *
     * @return array<string, string>
     */
    public function getOptionInputs(int $ratingId): array
    {
        if ($ratingId === 0) {
            // New rating: five options to create, keyed so the save controller
            // recognises them as new.
            return array_combine(
                array_map(static fn (int $i): string => 'add_' . $i, range(1, 5)),
                array_map('strval', range(1, 5))
            );
        }

        $collection = $this->optionCollectionFactory->create()
            ->addRatingFilter($ratingId)
            ->load();

        $inputs = [];
        $position = 1;

        foreach ($collection->getItems() as $option) {
            $code = (string) $option->getCode();
            $inputs[(string) $option->getId()] = $code !== '' ? $code : (string) $position;
            $position++;
        }

        // A rating with no option rows (possible if a save half-failed) still
        // needs five, or the storefront has nothing to render.
        return $inputs !== [] ? $inputs : $this->getOptionInputs(0);
    }
}
