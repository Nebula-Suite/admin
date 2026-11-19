<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Model\DataProvider;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Framework\Phrase;
use Magento\UrlRewriteGraphQl\Model\DataProvider\EntityDataProviderInterface;
use Nebula\LandingPage\Api\V1\LandingPageRepositoryInterface;
use Nebula\LandingPage\Model\PageAvailability;
use Nebula\LandingPage\Model\Resolver\LandingPage as LandingPageResolver;
use Nebula\LandingPage\Model\Resolver\RouteTypeResolver;

/**
 * Serves a landing page URL rewrite to the GraphQL `route` query. A page the store view does not
 * serve reads as not found, which `route` answers with null, as the storefront answers with a 404.
 */
class RouteDataProvider implements EntityDataProviderInterface
{
    public function __construct(
        private readonly LandingPageRepositoryInterface $repository,
        private readonly PageAvailability $availability,
        private readonly LandingPageResolver $resolver
    ) {
    }

    /**
     * @param string $entity_type
     * @param int $id
     * @param ResolveInfo|null $info
     * @param int|null $storeId
     * @return array<string, mixed>
     * @throws NoSuchEntityException when the store view does not serve the page
     */
    public function getData(string $entity_type, int $id, ?ResolveInfo $info = null, ?int $storeId = null): array
    {
        $storeId = (int) $storeId;
        $page = $this->repository->getById($id);

        if (!$this->availability->isAvailable($page, $storeId)) {
            throw new NoSuchEntityException(new Phrase('The landing page does not exist.'));
        }

        return $this->resolver->dataFor($page, $storeId) + ['type_id' => RouteTypeResolver::TYPE];
    }
}
