<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\Observer;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\Config\Value;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Nebula\Core\Model\Menu\SidebarCache;
use Nebula\Core\Observer\CleanSidebarCacheOnConfigChange;

class CleanSidebarCacheOnConfigChangeTest extends TestCase
{
    private CacheInterface&MockObject $cache;

    protected function setUp(): void
    {
        $this->cache = $this->createMock(CacheInterface::class);
    }

    public function testAChangedValueDropsTheRenderedSidebar(): void
    {
        $this->cache->expects($this->once())->method('clean');

        $this->execute($this->configValue(changed: true));
    }

    public function testAnUnchangedValueLeavesItAlone(): void
    {
        $this->cache->expects($this->never())->method('clean');

        $this->execute($this->configValue(changed: false));
    }

    /**
     * The event carries whatever was saved, and other code dispatches it too, so the
     * observer has to survive an object that is not a config value at all.
     */
    public function testSomethingOtherThanAConfigValueIsIgnored(): void
    {
        $this->cache->expects($this->never())->method('clean');

        $this->execute(new \stdClass());
    }

    private function execute(object $configData): void
    {
        $event = new Event(['config_data' => $configData]);
        $observer = new Observer(['event' => $event]);

        (new CleanSidebarCacheOnConfigChange(new SidebarCache($this->cache)))->execute($observer);
    }

    private function configValue(bool $changed): Value
    {
        $value = $this->createStub(Value::class);
        $value->method('isValueChanged')->willReturn($changed);

        return $value;
    }
}
