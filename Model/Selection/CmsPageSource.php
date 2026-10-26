<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Selection;

use Magento\Cms\Model\ResourceModel\Page\Collection;

/**
 * CMS pages by title or URL key, under `cms_page`.
 */
class CmsPageSource extends AbstractCmsSource
{
    /**
     * `Magento_Cms::save`, NOT `Magento_Cms::page`.
     *
     * Core's page grid is gated on `page`, but `Cms\Controller\Adminhtml\Page\Edit` declares
     * `save` — a child resource — and the edit screen is where these rows go. Declaring the
     * broader one would offer a row to a role that can list pages and cannot open one, which is
     * exactly the "you need more permissions" click the palette exists to never produce. The
     * block source is gated differently for the same reason, and the asymmetry is core's.
     */
    public function getAclResource(): string
    {
        return 'Magento_Cms::save';
    }

    protected function getCollectionName(): string
    {
        return Collection::class;
    }

    protected function getIdField(): string
    {
        return 'page_id';
    }

    protected function getRoute(): string
    {
        return 'cms/page/edit';
    }
}
