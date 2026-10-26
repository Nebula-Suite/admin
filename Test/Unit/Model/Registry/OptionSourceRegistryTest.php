<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit\Model\Registry;

use Magento\Framework\Data\OptionSourceInterface;
use Magento\Framework\ObjectManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Nebula\Component\Exception\UnknownAliasException;
use Nebula\Component\Model\Registry\OptionSourceRegistry;

class OptionSourceRegistryTest extends TestCase
{
    private ObjectManagerInterface&MockObject $objectManager;

    protected function setUp(): void
    {
        $this->objectManager = $this->createMock(ObjectManagerInterface::class);
    }

    public function testGetReturnsOptionSource(): void
    {
        $source = $this->createStub(OptionSourceInterface::class);
        $this->objectManager->method('get')->willReturn($source);

        $registry = new OptionSourceRegistry($this->objectManager, [
            'magento.tax.rate' => 'Vendor\\Source',
        ]);

        self::assertSame($source, $registry->get('magento.tax.rate'));
    }

    public function testUnknownAliasThrows(): void
    {
        $this->expectException(UnknownAliasException::class);
        (new OptionSourceRegistry($this->objectManager, []))->get('ghost');
    }

    /**
     * Most of Magento's option sources predate OptionSourceInterface (EAV
     * AbstractSource, Data\Collection, plain Option\ArrayInterface), so a bare
     * toOptionArray() is enough — the same rule FilterOptionSourceRegistry and
     * OptionSourceResolver::resolveFqcn() already apply.
     */
    public function testAcceptsLegacySourceExposingToOptionArray(): void
    {
        $source = new class {
            /** @return array<int, array<string, string>> */
            public function toOptionArray(): array
            {
                return [['value' => '1', 'label' => 'One']];
            }
        };
        $this->objectManager->method('get')->willReturn($source);

        $registry = new OptionSourceRegistry($this->objectManager, [
            'magento.locale' => 'Magento\\Config\\Model\\Config\\Source\\Locale',
        ]);

        self::assertSame($source, $registry->get('magento.locale'));
    }

    public function testRejectsObjectThatIsNeitherOptionSourceNorHasToOptionArray(): void
    {
        $this->objectManager->method('get')->willReturn(new \stdClass());

        $registry = new OptionSourceRegistry($this->objectManager, [
            'bad' => 'stdClass',
        ]);

        $this->expectException(\Magento\Framework\Exception\LocalizedException::class);
        $registry->get('bad');
    }
}
