<?php

declare(strict_types=1);

namespace Nebula\Core\ViewModel;

use Magento\Framework\View\Element\Block\ArgumentInterface;

class Dashboard implements ArgumentInterface
{
    /**
     * @param array<int, \Nebula\Core\Api\V1\DashboardActionProviderInterface> $actionProviders
     */
    public function __construct(
        private readonly array $actionProviders = []
    ) {
    }

    /**
     * "Needs attention" cards aggregated from the registered providers (only
     * those with a positive count). A provider that throws is skipped so one
     * bad source never breaks the dashboard.
     *
     * @return array<int, array{label: string, count: int, url: string, description?: string}>
     */
    public function getActionCards(): array
    {
        $cards = [];
        foreach ($this->actionProviders as $provider) {
            if (!$provider instanceof \Nebula\Core\Api\V1\DashboardActionProviderInterface) {
                continue;
            }
            try {
                foreach ($provider->getActions() as $card) {
                    if ((int) ($card['count'] ?? 0) > 0 && !empty($card['label']) && !empty($card['url'])) {
                        $cards[] = $card;
                    }
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return $cards;
    }
}
