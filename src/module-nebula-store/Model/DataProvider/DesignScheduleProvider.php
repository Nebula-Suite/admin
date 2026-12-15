<?php

declare(strict_types=1);

namespace Nebula\Store\Model\DataProvider;

use Magento\Theme\Model\DesignFactory;
use Nebula\Component\Api\V1\DataProviderInterface;

/**
 * Loads one row of the design schedule (`design_change`) into the NebulaForm
 * fields.
 *
 * Field keys are bare here — `store_id`, not `design[store_id]` — because the
 * form declares `settings.fieldPrefix: "design"`, which prefixes the submit
 * names only. That matches the core form, which builds bare fields and then
 * calls `setFieldNameSuffix('design')`, and it is what
 * `System\Design\Save` reads: the controller filters `$data['design']` and
 * takes the record id from the request rather than the POST.
 */
class DesignScheduleProvider implements DataProviderInterface
{
    public function __construct(
        private readonly DesignFactory $designFactory
    ) {
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function getData(array $config, array $params = []): array
    {
        $entityId = $params['entityId'] ?? null;

        if ($entityId === null || $entityId === '') {
            return [];
        }

        $design = $this->designFactory->create()->load((int) $entityId);

        if (!$design->getId()) {
            return [];
        }

        return [
            'design_change_id' => $design->getId(),
            'store_id' => $design->getStoreId(),
            'design' => $design->getDesign(),
            'date_from' => $design->getDateFrom(),
            'date_to' => $design->getDateTo(),
        ];
    }
}
