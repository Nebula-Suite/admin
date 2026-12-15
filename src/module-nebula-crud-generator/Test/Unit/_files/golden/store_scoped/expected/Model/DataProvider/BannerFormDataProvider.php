<?php

declare(strict_types=1);

namespace Vendor\Module\Model\DataProvider;

use Magento\Framework\Exception\NoSuchEntityException;
use Nebula\Component\Api\V1\FormDataProviderInterface;
use Vendor\Module\Api\BannerRepositoryInterface;

class BannerFormDataProvider implements FormDataProviderInterface
{
    public function __construct(private readonly BannerRepositoryInterface $repository)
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
            $banner = $this->repository->getById((int) $entityId);
            return $banner->getData();
        } catch (NoSuchEntityException $e) {
            return [];
        }
    }
}
