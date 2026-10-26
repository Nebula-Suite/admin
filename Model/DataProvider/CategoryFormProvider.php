<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\DataProvider;

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Framework\App\RequestInterface;
use Nebula\Component\Api\V1\FormDataProviderInterface;

class CategoryFormProvider implements FormDataProviderInterface
{
    public function __construct(
        private readonly CategoryRepositoryInterface $categoryRepository,
        private readonly RequestInterface $request
    ) {
    }

    public function getData(array $config, array $params = []): array
    {
        $entityId = $params['entityId'] ?? null;

        if ($entityId === null) {
            // New category: seed parent_id / store_id from request params so
            // the EAV form block can resolve the attribute group layout.
            $defaults = [];
            $parentId = (string) ($this->request->getParam('parent') ?? '');
            if ($parentId !== '') {
                $defaults['parent_id'] = $parentId;
            }
            $storeId = (string) ($this->request->getParam('store') ?? '');
            if ($storeId !== '') {
                $defaults['store_id'] = $storeId;
            }
            return $defaults;
        }

        try {
            $storeId = (int) ($params['storeId'] ?? $this->request->getParam('store', 0));
            $category = $this->categoryRepository->get((int) $entityId, $storeId);
        } catch (\Magento\Framework\Exception\NoSuchEntityException $e) {
            return [];
        }

        $data = $category->getData();
        $data['_entity'] = $category;
        // Parent path for the form header, so you can tell which "Tops" (Women / Tops vs Men / Tops).
        $data['_path_label'] = $this->buildPathLabel($category);

        return $data;
    }

    /**
     * Human-readable ancestor path for the header, e.g. "Women / Tops". Skips the root catalog and the
     * store root ("Default Category") so it reads like the storefront breadcrumb.
     *
     * @param \Magento\Catalog\Model\Category $category
     */
    private function buildPathLabel($category): string
    {
        $pathIds = $category->getPathIds();
        if (!is_array($pathIds) || count($pathIds) <= 2) {
            return '';
        }

        $names = [];
        foreach ($pathIds as $index => $id) {
            if ($index < 2) {
                continue; // skip root catalog (1) and the store root ("Default Category").
            }
            try {
                $names[] = (string) $this->categoryRepository->get((int) $id)->getName();
            } catch (\Throwable) {
                // Skip an unresolvable ancestor rather than fail the form.
            }
        }

        return implode(' / ', array_filter($names));
    }
}
