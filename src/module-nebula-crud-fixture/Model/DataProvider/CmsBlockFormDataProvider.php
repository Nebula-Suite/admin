<?php

declare(strict_types=1);

namespace Nebula\CrudFixture\Model\DataProvider;

use Magento\Framework\Exception\NoSuchEntityException;
use Nebula\Component\Api\V1\FormDataProviderInterface;
use Nebula\CrudFixture\Api\V1\CmsBlockRepositoryInterface;

class CmsBlockFormDataProvider implements FormDataProviderInterface
{
    public function __construct(private readonly CmsBlockRepositoryInterface $repository)
    {
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function getData(array $config, array $params = []): array
    {
        $entityId = $params['entityId'] ?? null;
        if ($entityId === null) {
            return [];
        }

        try {
            $cmsBlock = $this->repository->getById((int) $entityId);
            return $cmsBlock->getData();
        } catch (NoSuchEntityException $e) {
            return [];
        }
    }
}
