<?php

declare(strict_types=1);

namespace Vendor\Module\Model\DataProvider;

use Magento\Framework\Exception\NoSuchEntityException;
use Nebula\Component\Api\V1\FormDataProviderInterface;
use Vendor\Module\Api\WidgetRepositoryInterface;

class WidgetFormDataProvider implements FormDataProviderInterface
{
    public function __construct(private readonly WidgetRepositoryInterface $repository)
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
            $widget = $this->repository->getById((int) $entityId);
            return $widget->getData();
        } catch (NoSuchEntityException $e) {
            return [];
        }
    }
}
