<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\DataProvider;

use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\SalesRule\Model\ResourceModel\Rule as RuleResource;
use Magento\SalesRule\Model\RuleFactory;
use Nebula\Theme\Model\DataProvider\SalesRuleProvider;
use PHPUnit\Framework\TestCase;

/**
 * A refused cart rule save keeps what the merchant typed: core's Save controller parks the posted
 * values in the DataPersistor under `sale_rule` and the form provider must hand them back once.
 */
class SalesRuleProviderTest extends TestCase
{
    private function provider(DataPersistorInterface $dataPersistor, ?RuleFactory $factory = null): SalesRuleProvider
    {
        return new SalesRuleProvider(
            $factory ?? $this->createStub(RuleFactory::class),
            $this->createStub(RuleResource::class),
            $dataPersistor
        );
    }

    public function testANewRuleGetsTheInputOfTheRefusedSaveBackAndTheKeyIsCleared(): void
    {
        $input = ['name' => 'Spring', 'coupon_code' => 'TAKEN', 'discount_amount' => '10'];
        $dataPersistor = $this->createMock(DataPersistorInterface::class);
        $dataPersistor->method('get')->with('sale_rule')->willReturn($input);
        $dataPersistor->expects($this->once())->method('clear')->with('sale_rule');

        $this->assertSame($input, $this->provider($dataPersistor)->getData([]));
    }

    public function testANewRuleWithNothingPersistedStaysEmpty(): void
    {
        $dataPersistor = $this->createStub(DataPersistorInterface::class);
        $dataPersistor->method('get')->willReturn(null);

        $this->assertSame([], $this->provider($dataPersistor)->getData([], ['entityId' => null]));
    }

    public function testAnExistingRuleLeavesThePersistedInputAlone(): void
    {
        $dataPersistor = $this->createMock(DataPersistorInterface::class);
        $dataPersistor->expects($this->never())->method('get');
        $dataPersistor->expects($this->never())->method('clear');
        $factory = $this->createStub(RuleFactory::class);
        $factory->method('create')->willReturn(new class {
            public function load(int $id): object
            {
                return new class {
                    public function getId(): ?int
                    {
                        return null;
                    }
                };
            }
        });

        $this->assertSame([], $this->provider($dataPersistor, $factory)->getData([], ['entityId' => 5]));
    }
}
