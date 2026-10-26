<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit\Model;

use Magento\Directory\Model\Currency;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Component\Model\BaseCurrencySymbol;
use PHPUnit\Framework\TestCase;

class BaseCurrencySymbolTest extends TestCase
{
    public function testItReturnsTheSymbolOfTheAdminScopeBaseCurrency(): void
    {
        self::assertSame('€', $this->symbolFor('€', 'EUR'));
    }

    public function testItFallsBackToTheCodeWhenTheCurrencyHasNoSymbol(): void
    {
        self::assertSame('CHF', $this->symbolFor(null, 'CHF'));
    }

    public function testItReadsTheBaseCurrencyOfTheStoreItIsAskedFor(): void
    {
        self::assertSame('£', $this->symbolFor('£', 'GBP', 3));
    }

    private function symbolFor(?string $symbol, string $code, ?int $storeId = null): string
    {
        $currency = $this->createStub(Currency::class);
        $currency->method('getCurrencySymbol')->willReturn($symbol);
        $currency->method('getCode')->willReturn($code);
        $store = $this->createStub(Store::class);
        $store->method('getBaseCurrency')->willReturn($currency);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->expects(self::once())->method('getStore')->with($storeId ?? 0)->willReturn($store);

        return (new BaseCurrencySymbol($storeManager))->get($storeId);
    }
}
