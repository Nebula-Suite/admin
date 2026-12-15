<?php

declare(strict_types=1);

namespace Nebula\Upgrade\ViewModel;

use Magento\Framework\View\Element\Block\ArgumentInterface;
use Nebula\Upgrade\Model\Upsell;

/**
 * The "Free vs Pro" screen: the whole catalogue in one place, so a merchant on the free
 * admin can see every paid feature without having to stumble onto the control that hints at it.
 *
 * It reads the free-side catalogue only. Nothing here knows a Pro class. The screen only renders
 * on a Free install: {@see Upsell::isMarketingEnabled()} is false once Pro is installed.
 */
class ProFeatures implements ArgumentInterface
{
    public function __construct(private readonly Upsell $upsell)
    {
    }

    /**
     * Whether the marketing surfaces are on at all. The controller refuses the page when this is
     * false; the template checks it too, so a layout that renders the block some other way cannot
     * bypass the reseller's switch.
     */
    public function isEnabled(): bool
    {
        return $this->upsell->isMarketingEnabled();
    }

    /**
     * The catalogue, grouped for display: [group label => list of features].
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function getGroupedFeatures(): array
    {
        $grouped = [];
        foreach ($this->upsell->getCatalogue() as $feature) {
            $grouped[$feature['groupLabel']][] = $feature;
        }

        return $grouped;
    }

    public function getCtaLabel(): string
    {
        return $this->upsell->getCtaLabel();
    }

    public function getCtaUrl(): string
    {
        return $this->upsell->getCtaUrl();
    }

    /**
     * The reseller's own introduction, or '' when they have not written one.
     */
    public function getIntro(): string
    {
        return $this->upsell->getMessageOverride();
    }
}
