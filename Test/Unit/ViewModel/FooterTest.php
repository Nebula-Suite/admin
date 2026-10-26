<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\ViewModel;

use Magento\Framework\App\ProductMetadataInterface;
use Magento\Framework\Module\PackageInfo;
use Nebula\Core\ViewModel\Footer;
use PHPUnit\Framework\TestCase;

/**
 * The footer names the product as "Nebula" since the Pro rename (Nebula-Admin#487).
 */
class FooterTest extends TestCase
{
    /**
     * @return void
     */
    public function testNamesTheProductNebula(): void
    {
        $footer = new Footer(
            $this->createStub(ProductMetadataInterface::class),
            $this->createStub(PackageInfo::class)
        );

        $this->assertSame('Nebula', $footer->getNebulaName());
    }
}
