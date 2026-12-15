<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\DataProvider;

use Magento\Search\Model\QueryFactory;
use Nebula\Component\Api\V1\DataProviderInterface;

/**
 * Loads a search query (Search Term) into the NebulaForm fields. Field keys
 * match the stock save controller params, so the converted form posts to the
 * stock search/term/save unchanged. The num_results / popularity stats are
 * computed and read-only in the stock form, so they are not editable here.
 */
class SearchTermProvider implements DataProviderInterface
{
    public function __construct(
        private readonly QueryFactory $queryFactory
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

        if ($entityId === null) {
            return [];
        }

        $query = $this->queryFactory->create()->load((int) $entityId);

        if (!$query->getId()) {
            return [];
        }

        return [
            'query_id' => $query->getId(),
            'query_text' => $query->getQueryText(),
            'store_id' => $query->getStoreId(),
            'redirect' => $query->getRedirect(),
            'display_in_terms' => (string) $query->getDisplayInTerms(),
        ];
    }
}
