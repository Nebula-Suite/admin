<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Selection;

use Magento\Cms\Model\ResourceModel\Block\Collection;

/**
 * CMS blocks by title or identifier, under `cms_block`.
 *
 * The identifier is the point: it is what a `{{block id="…"}}` directive names, so finding the
 * block behind a directive is a copy, a Cmd-K and a paste rather than a scroll through a grid.
 */
class CmsBlockSource extends AbstractCmsSource
{
    /** `Cms\Controller\Adminhtml\Block\Edit` inherits this from its parent controller. */
    public function getAclResource(): string
    {
        return 'Magento_Cms::block';
    }

    protected function getCollectionName(): string
    {
        return Collection::class;
    }

    protected function getIdField(): string
    {
        return 'block_id';
    }

    protected function getRoute(): string
    {
        return 'cms/block/edit';
    }
}
