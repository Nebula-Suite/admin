<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\ViewModel;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\DistributionMetadataInterface;
use Magento\Framework\App\ProductMetadataInterface;
use Magento\Framework\App\State;
use Nebula\Core\Model\Edition;
use Nebula\Theme\ViewModel\ShopInfo;
use PHPUnit\Framework\TestCase;

/**
 * The popover names the platform it runs on: Magento on plain Magento, the distribution
 * plus the Magento it is based on on Mage-OS.
 */
class ShopInfoPlatformTest extends TestCase
{
    /**
     * @return void
     */
    public function testPlainMagento(): void
    {
        $metadata = $this->createStub(ProductMetadataInterface::class);
        $metadata->method('getVersion')->willReturn('2.4.9');
        $shopInfo = $this->shopInfo($metadata);

        $this->assertSame('Magento', $shopInfo->getPlatformName());
        $this->assertSame('2.4.9', $shopInfo->getPlatformVersion());
        $this->assertNull($shopInfo->getBaseMagentoVersion());
    }

    /**
     * @return void
     */
    public function testDistribution(): void
    {
        if (!interface_exists(DistributionMetadataInterface::class)) {
            $this->markTestSkipped('DistributionMetadataInterface ships with Mage-OS only.');
        }

        $metadata = new class implements ProductMetadataInterface, DistributionMetadataInterface {
            public function getVersion()
            {
                return '2.4.9';
            }

            public function getEdition()
            {
                return 'Community';
            }

            public function getName()
            {
                return 'Magento';
            }

            public function getDistributionVersion()
            {
                return '4.0.0';
            }

            public function getDistributionName()
            {
                return 'Mage-OS';
            }
        };
        $shopInfo = $this->shopInfo($metadata);

        $this->assertSame('Mage-OS', $shopInfo->getPlatformName());
        $this->assertSame('4.0.0', $shopInfo->getPlatformVersion());
        $this->assertSame('2.4.9', $shopInfo->getBaseMagentoVersion());
    }

    /**
     * @param ProductMetadataInterface $metadata
     * @return ShopInfo
     */
    private function shopInfo(ProductMetadataInterface $metadata): ShopInfo
    {
        return new ShopInfo(
            $metadata,
            $this->createStub(State::class),
            $this->createStub(DeploymentConfig::class),
            new Edition()
        );
    }
}
