<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\ViewModel;

use Magento\Framework\App\DistributionMetadataInterface;
use Magento\Framework\App\ProductMetadataInterface;
use Magento\Framework\Module\PackageInfo;
use Nebula\Core\ViewModel\Footer;
use PHPUnit\Framework\TestCase;

/**
 * Mage-OS answers ProductMetadataInterface as Magento on purpose; its own name and version
 * are on DistributionMetadataInterface. The footer must prefer them and fall back otherwise.
 */
class FooterDistroTest extends TestCase
{
    /**
     * @return void
     */
    public function testPlainMagentoKeepsEditionMapping(): void
    {
        $metadata = $this->createStub(ProductMetadataInterface::class);
        $metadata->method('getName')->willReturn('Magento');
        $metadata->method('getEdition')->willReturn('Community');
        $metadata->method('getVersion')->willReturn('2.4.9');

        $this->assertSame('Magento Open Source 2.4.9', $this->footer($metadata)->getDistroLabel());
    }

    /**
     * @return void
     */
    public function testDistributionMetadataWinsAndSkipsEdition(): void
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

        $this->assertSame('Mage-OS 4.0.0', $this->footer($metadata)->getDistroLabel());
    }

    /**
     * @param ProductMetadataInterface $metadata
     * @return Footer
     */
    private function footer(ProductMetadataInterface $metadata): Footer
    {
        return new Footer($metadata, $this->createStub(PackageInfo::class));
    }
}
