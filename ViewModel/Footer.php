<?php

declare(strict_types=1);

namespace Nebula\Core\ViewModel;

use Magento\Framework\App\DistributionMetadataInterface;
use Magento\Framework\App\ProductMetadataInterface;
use Magento\Framework\Module\PackageInfo;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * What the admin footer says it is running.
 *
 * Two products are on screen and the footer named only one of them. Nebula is the
 * admin the merchant is looking at, and the distribution underneath it is whatever
 * Magento-compatible platform this happens to be: Magento Open Source, Adobe
 * Commerce, Mage-OS. Both are read rather than written down, and a version typed
 * into a template is a version that is wrong by the next release. It already
 * was: the sidebar said "v1.0" against a package at 1.0.0-rc1.
 *
 * Mage-OS keeps `ProductMetadataInterface` answering as Magento on purpose, so
 * extensions that check for Magento keep working. Its own name and version are on
 * `DistributionMetadataInterface`, which only its metadata implements. Where that
 * is present it wins; elsewhere the Magento answers are used unchanged.
 */
class Footer implements ArgumentInterface
{
    private const MODULE = 'Nebula_Core';

    public function __construct(
        private readonly ProductMetadataInterface $productMetadata,
        private readonly PackageInfo $packageInfo
    ) {
    }

    /**
     * The admin's own version, from the package rather than from a template.
     */
    public function getNebulaVersion(): string
    {
        return (string) $this->packageInfo->getVersion(self::MODULE);
    }

    public function getNebulaName(): string
    {
        return 'Nebula';
    }

    /**
     * The distribution's own name for itself: "Mage-OS" from its distribution
     * metadata, otherwise whatever the product metadata calls itself ("Magento").
     */
    public function getDistroName(): string
    {
        if ($this->productMetadata instanceof DistributionMetadataInterface) {
            return (string) $this->productMetadata->getDistributionName();
        }

        return (string) $this->productMetadata->getName();
    }

    /**
     * Edition as the distribution words it, with Magento's "Community" spelled the
     * way its own marketing does. Empty when the distribution does not use editions,
     * which includes Mage-OS: its metadata still reports Magento's "Community".
     */
    public function getDistroEdition(): string
    {
        if ($this->productMetadata instanceof DistributionMetadataInterface) {
            return '';
        }

        $edition = (string) $this->productMetadata->getEdition();

        return match ($edition) {
            'Community' => 'Open Source',
            'Enterprise' => 'Commerce',
            default => $edition,
        };
    }

    public function getDistroVersion(): string
    {
        if ($this->productMetadata instanceof DistributionMetadataInterface) {
            return (string) $this->productMetadata->getDistributionVersion();
        }

        return (string) $this->productMetadata->getVersion();
    }

    /**
     * "Magento Open Source 2.4.9", or "Mage-OS 1.2.3" where there is no edition.
     */
    public function getDistroLabel(): string
    {
        return trim(implode(' ', array_filter([
            $this->getDistroName(),
            $this->getDistroEdition(),
            $this->getDistroVersion(),
        ])));
    }
}
