<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Test\Unit\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use PHPUnit\Framework\TestCase;
use Nebula\Merchandiser\Model\Config;

/**
 * These numbers become a page size on a database read, so "the config said so"
 * is not a good enough reason to honour one.
 */
class ConfigTest extends TestCase
{
    public function testDefaultsMatchHyvaKeyForKey(): void
    {
        $config = $this->config([]);

        self::assertTrue($config->isEnabled());
        self::assertSame(3, $config->minQueryLength());
        self::assertSame(4, $config->gridColumns());
        self::assertSame(24, $config->pageSize());
        self::assertTrue($config->addsToTop());
        self::assertTrue($config->searchIncludesAssigned());
        self::assertFalse($config->searchIncludesDisabled());
        self::assertFalse($config->searchIncludesInvisible());
    }

    public function testAnAbsurdPageSizeIsClampedNotHonoured(): void
    {
        self::assertSame(100, $this->config(['page_size' => 100000])->pageSize());
        self::assertSame(12, $this->config(['page_size' => 0])->pageSize());
        self::assertSame(12, $this->config(['page_size' => -5])->pageSize());
    }

    public function testColumnsAndQueryLengthAreClampedToTheirDocumentedRanges(): void
    {
        self::assertSame(8, $this->config(['grid_columns' => 40])->gridColumns());
        self::assertSame(1, $this->config(['grid_columns' => 0])->gridColumns());
        self::assertSame(10, $this->config(['search_min_query_length' => 99])->minQueryLength());
        self::assertSame(1, $this->config(['search_min_query_length' => 0])->minQueryLength());
    }

    /**
     * An empty string is what a cleared admin field stores, and it must read as
     * "unset" rather than as zero.
     */
    public function testAnEmptyStringFallsBackToTheDefault(): void
    {
        self::assertSame(24, $this->config(['page_size' => ''])->pageSize());
        self::assertTrue($this->config(['enabled' => ''])->isEnabled());
    }

    public function testAFlagSetToZeroIsRespected(): void
    {
        self::assertFalse($this->config(['enabled' => '0'])->isEnabled());
        self::assertFalse($this->config(['add_to_top' => '0'])->addsToTop());
        self::assertTrue($this->config(['search_include_disabled' => '1'])->searchIncludesDisabled());
    }

    /**
     * @param array<string, mixed> $values
     */
    private function config(array $values): Config
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn (string $path) => $values[substr($path, strlen(Config::XML_PATH))] ?? null
        );

        return new Config($scopeConfig);
    }
}
