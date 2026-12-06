<?php

declare(strict_types=1);

namespace Nebula\System\Test\Unit\Model\System\Message;

use Magento\Framework\FlagManager;
use Nebula\System\Model\Bfcache\StatusStore;
use Nebula\System\Model\System\Message\BfcacheBlocked;
use PHPUnit\Framework\TestCase;

class BfcacheBlockedTest extends TestCase
{
    private function message(mixed $stored): BfcacheBlocked
    {
        $flags = $this->createStub(FlagManager::class);
        $flags->method('getFlagData')->willReturn($stored);

        return new BfcacheBlocked(new StatusStore($flags));
    }

    public function testHiddenOnCleanInstallAndBeforeFirstCheck(): void
    {
        $this->assertFalse($this->message([])->isDisplayed());
        $this->assertFalse($this->message(null)->isDisplayed());
    }

    public function testShownWhileABlockerIsStored(): void
    {
        $this->assertTrue($this->message(['cache-control-no-store'])->isDisplayed());
    }
}
