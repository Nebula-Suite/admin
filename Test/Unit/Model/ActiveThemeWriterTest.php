<?php

declare(strict_types=1);

namespace Nebula\ThemeSwitcher\Test\Unit\Model;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use PHPUnit\Framework\TestCase;
use Nebula\ThemeSwitcher\Helper\Config;
use Nebula\ThemeSwitcher\Model\ActiveThemeWriter;

/**
 * Both settings, or the install ends up in the state this class exists to prevent: the field in
 * Stores > Configuration naming one theme while the admin renders another, which is what a
 * half-applied switch looked like the day it was found.
 */
class ActiveThemeWriterTest extends TestCase
{
    /** @var array<string, string> path => value */
    private array $saved = [];

    /** @var list<string> */
    private array $cleaned = [];

    public function testWritesBothConfigPathsInTheDefaultScope(): void
    {
        $this->writer()->write('Magento/backend');

        $this->assertSame(
            [
                Config::XML_PATH_ACTIVE_THEME => 'Magento/backend',
                Config::XML_PATH_SHARED_ACTIVE_THEME => 'Magento/backend',
            ],
            $this->saved
        );
    }

    /**
     * The theme is resolved from merged config and rendered through layout and block output, so
     * those three have to go. Nothing else does: full_page and compiled_config cost seconds of
     * rebuild and hold nothing that decides the admin theme.
     */
    public function testCleansOnlyTheCachesTheSwitchDependsOn(): void
    {
        $this->writer()->write('Nebula/backend');

        $this->assertSame(['config', 'layout', 'block_html'], $this->cleaned);
    }

    private function writer(): ActiveThemeWriter
    {
        $configWriter = $this->createStub(WriterInterface::class);
        $configWriter->method('save')->willReturnCallback(
            function (string $path, $value, string $scope, $scopeId): void {
                $this->assertSame(ScopeConfigInterface::SCOPE_TYPE_DEFAULT, $scope);
                $this->assertSame(0, $scopeId);
                $this->saved[$path] = (string) $value;
            }
        );

        $cacheTypeList = $this->createStub(TypeListInterface::class);
        $cacheTypeList->method('cleanType')->willReturnCallback(
            function (string $type): void {
                $this->cleaned[] = $type;
            }
        );

        return new ActiveThemeWriter($configWriter, $cacheTypeList);
    }
}
