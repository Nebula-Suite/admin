<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\DataProvider;

use Magento\Search\Api\SynonymGroupRepositoryInterface;
use Nebula\Component\Api\V1\DataProviderInterface;

/**
 * Loads one synonym group into the NebulaForm fields.
 *
 * `scope_id` is the composite the save controller expects and the stored row
 * does not have: `Synonyms\Save` splits the posted value on a colon into
 * `website_id` and `store_id`, so the form has to compose it back the same way
 * for the select to preselect the group's current scope.
 */
class SynonymGroupProvider implements DataProviderInterface
{
    public function __construct(
        private readonly SynonymGroupRepositoryInterface $synonymGroupRepository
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

        $group = $this->synonymGroupRepository->get((int) $entityId);

        if (!$group->getGroupId()) {
            return [];
        }

        return [
            'group_id' => $group->getGroupId(),
            'scope_id' => $group->getWebsiteId() . ':' . $group->getStoreId(),
            'synonyms' => $group->getSynonymGroup(),
        ];
    }
}
