<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Model\Resolver;

use Magento\Framework\GraphQl\Query\Resolver\TypeResolverInterface;

/**
 * Tells the `route` query's RoutableInterface that a landing page rewrite is a NebulaLandingPage.
 */
class RouteTypeResolver implements TypeResolverInterface
{
    public const TYPE = 'NEBULA_LANDING_PAGE';

    /**
     * @param array<string, mixed> $data
     * @return string the GraphQL type name, or empty when the data is not a landing page
     */
    public function resolveType(array $data): string
    {
        return ($data['type_id'] ?? '') === self::TYPE ? 'NebulaLandingPage' : '';
    }
}
