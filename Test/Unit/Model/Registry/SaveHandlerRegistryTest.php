<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit\Model\Registry;

use Magento\Framework\ObjectManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Nebula\Component\Api\V1\FormSaveHandlerInterface;
use Nebula\Component\Exception\UnknownAliasException;
use Nebula\Component\Model\Registry\SaveHandlerRegistry;

class SaveHandlerRegistryTest extends TestCase
{
    private ObjectManagerInterface&MockObject $objectManager;

    protected function setUp(): void
    {
        $this->objectManager = $this->createMock(ObjectManagerInterface::class);
    }

    public function testGetResolvesHandler(): void
    {
        $handler = $this->createStub(FormSaveHandlerInterface::class);
        $this->objectManager->method('get')->willReturn($handler);

        $registry = new SaveHandlerRegistry($this->objectManager, [
            'customer.group.save' => 'Vendor\\Handler',
        ]);

        self::assertSame($handler, $registry->get('customer.group.save'));
    }

    public function testGetThrowsOnUnknownAlias(): void
    {
        $this->expectException(UnknownAliasException::class);
        (new SaveHandlerRegistry($this->objectManager, []))->get('ghost');
    }

    public function testGetRejectsNonHandlerInstance(): void
    {
        $this->objectManager->method('get')->willReturn(new \stdClass());

        $registry = new SaveHandlerRegistry($this->objectManager, [
            'bad' => 'stdClass',
        ]);

        $this->expectException(\Magento\Framework\Exception\LocalizedException::class);
        $registry->get('bad');
    }
}
