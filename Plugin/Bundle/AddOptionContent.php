<?php

declare(strict_types=1);

namespace Nebula\Theme\Plugin\Bundle;

use Magento\Bundle\Model\ResourceModel\Option\Collection;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Theme\Model\Bundle\OptionContent;

/**
 * Puts each bundle option's description, picture and view on the storefront's option collection, as
 * `nebula_description`, `nebula_image` (media-relative), `nebula_image_url` and `nebula_view` ('' for
 * auto), with one query per collection. A storefront theme reads them as plain data and needs no Nebula class.
 */
class AddOptionContent
{
    private const BUSY = 'nebula_option_content_busy';

    public function __construct(
        private readonly OptionContent $content,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * @param Collection $subject
     * @param Collection $result
     * @return Collection
     */
    public function afterLoad(Collection $subject, Collection $result): Collection
    {
        // getItems() calls load(), which runs this plugin again: without the flag that never ends.
        if ($subject->getFlag(self::BUSY)) {
            return $result;
        }
        $subject->setFlag(self::BUSY, true);
        try {
            $this->fill($subject);
        } finally {
            $subject->setFlag(self::BUSY, false);
        }
        return $result;
    }

    /**
     * Reads only options not filled yet, so a loaded collection costs no second query.
     *
     * @param Collection $subject
     * @return void
     */
    private function fill(Collection $subject): void
    {
        $fresh = array_filter($subject->getItems(), static fn ($option) => !$option->hasData('nebula_description'));
        if ($fresh === []) {
            return;
        }

        $content = $this->content->read(
            array_map(static fn ($option) => (int) $option->getData('option_id'), $fresh),
            (int) $this->storeManager->getStore()->getId()
        );
        foreach ($fresh as $option) {
            $found = $content[(int) $option->getData('option_id')] ?? null;
            $option->setData('nebula_description', $found['description'] ?? '');
            $option->setData('nebula_image', $found['image'] ?? '');
            $option->setData('nebula_image_url', $found['image_url'] ?? '');
            $option->setData('nebula_view', $found['view'] ?? '');
        }
    }
}
