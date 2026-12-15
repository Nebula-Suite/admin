<?php

declare(strict_types=1);

namespace {{namespace}}\Model\DataProvider;

use Magento\Framework\Exception\NoSuchEntityException;
use Nebula\Component\Api\V1\FormDataProviderInterface;
use {{namespace}}\Api\{{entity}}RepositoryInterface;

class {{entity}}FormDataProvider implements FormDataProviderInterface
{
    public function __construct(private readonly {{entity}}RepositoryInterface $repository)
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
            ${{entityVariable}} = $this->repository->getById(({{primaryKeyPhpType}}) $entityId);
            return ${{entityVariable}}->getData();
        } catch (NoSuchEntityException $e) {
            return [];
        }
    }
}
