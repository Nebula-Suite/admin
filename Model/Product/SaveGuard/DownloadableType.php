<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Product\SaveGuard;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Framework\App\Request\Http;

/**
 * Keeps a downloadable product downloadable when the downloadable section did not render.
 *
 * Core leaves the links alone when no `downloadable` field is posted, but its type transition then turns the
 * product into a virtual or simple one, stranding the links. Rebuilding the link payload from storage would make
 * core re-save every link, so the type is held instead.
 */
class DownloadableType implements SectionPreserverInterface
{
    public const TYPE = 'downloadable';

    public function __construct(
        private readonly HeldTypes $heldTypes
    ) {
    }

    /**
     * @param \Magento\Catalog\Api\Data\ProductInterface $stored
     * @param \Magento\Framework\App\Request\Http $request
     * @return void
     */
    public function preserve(ProductInterface $stored, Http $request): void
    {
        if ($stored->getTypeId() === self::TYPE && $request->getPost(self::TYPE) === null) {
            $this->heldTypes->hold((int) $stored->getId(), self::TYPE);
        }
    }
}
