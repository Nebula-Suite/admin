<?php

declare(strict_types=1);

namespace Nebula\Core\Model\Brief;

use Magento\Framework\AuthorizationInterface;
use Nebula\Core\Api\V1\BriefBlockProviderInterface;
use Nebula\Core\Api\V1\BriefScopeInterface;
use Psr\Log\LoggerInterface;

/**
 * Collects the Morning Brief blocks the current admin may see. A provider the admin has
 * no ACL for is never asked, and a provider that throws is logged and skipped, so one
 * bad source cannot take the whole tab down.
 */
class BlockPool
{
    /**
     * @param array<string, BriefBlockProviderInterface> $providers keyed by block id
     */
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly LoggerInterface $logger,
        private readonly array $providers = []
    ) {
    }

    /**
     * @param BriefScopeInterface $scope
     * @return array<int, array{id: string, title: string, rows: array<int, array<string, mixed>>}>
     *         blocks with at least one row, in sort order
     */
    public function getBlocks(BriefScopeInterface $scope): array
    {
        $allowed = [];
        foreach ($this->providers as $provider) {
            if (!$provider instanceof BriefBlockProviderInterface) {
                continue;
            }
            $resource = $provider->getAclResource();
            if ($resource !== null && !$this->authorization->isAllowed($resource)) {
                continue;
            }
            $allowed[] = $provider;
        }
        usort(
            $allowed,
            static fn (BriefBlockProviderInterface $a, BriefBlockProviderInterface $b): int
                => $a->getSortOrder() <=> $b->getSortOrder()
        );

        $blocks = [];
        foreach ($allowed as $provider) {
            try {
                $rows = $provider->getRows($scope);
            } catch (\Throwable $e) {
                $this->logger->warning('Morning Brief block failed', [
                    'block' => $provider->getId(),
                    'exception' => $e,
                ]);
                continue;
            }
            if ($rows !== []) {
                $blocks[] = ['id' => $provider->getId(), 'title' => $provider->getTitle(), 'rows' => $rows];
            }
        }

        return $blocks;
    }
}
