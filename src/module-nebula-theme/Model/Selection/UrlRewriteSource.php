<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Selection;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\ObjectManagerInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\UrlRewrite\Model\ResourceModel\UrlRewriteCollection;

/**
 * URL rewrites by request or target path, under `url_rewrite`.
 *
 * The request path is what a merchant has in hand (a URL from a customer, a 404 in a report), so
 * it is the title; the target and the store view qualify it, because one path can exist once per
 * store view.
 */
class UrlRewriteSource extends AbstractRecordSource
{
    public function __construct(
        ObjectManagerInterface $objectManager,
        UrlInterface $urlBuilder,
        private readonly StoreManagerInterface $storeManager
    ) {
        parent::__construct($objectManager, $urlBuilder);
    }

    /** `Magento\UrlRewrite\Controller\Adminhtml\Url\Rewrite`, which its Edit action inherits. */
    public function getAclResource(): string
    {
        return 'Magento_UrlRewrite::urlrewrite';
    }

    protected function getCollectionName(): string
    {
        return UrlRewriteCollection::class;
    }

    protected function getIdField(): string
    {
        return 'url_rewrite_id';
    }

    protected function getSearchFields(): array
    {
        return ['request_path', 'target_path'];
    }

    protected function getSortField(): string
    {
        return 'request_path';
    }

    protected function getRoute(): string
    {
        return 'adminhtml/url_rewrite/edit';
    }

    protected function getRouteParam(): string
    {
        return 'id';
    }

    protected function describe(DataObject $entity): array
    {
        return [
            'label' => (string) $entity->getData('request_path'),
            'meta' => implode(' · ', array_filter([
                '→ ' . $entity->getData('target_path'),
                $this->storeCode((int) $entity->getData('store_id')),
            ])),
        ];
    }

    /**
     * @param int $storeId
     * @return string
     */
    private function storeCode(int $storeId): string
    {
        try {
            return (string) $this->storeManager->getStore($storeId)->getCode();
        } catch (NoSuchEntityException) {
            return '';
        }
    }
}
