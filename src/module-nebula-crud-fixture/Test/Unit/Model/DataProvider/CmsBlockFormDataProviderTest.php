<?php

declare(strict_types=1);

namespace Nebula\CrudFixture\Test\Unit\Model\DataProvider;

use Magento\Framework\Exception\NoSuchEntityException;
use Nebula\CrudFixture\Api\V1\CmsBlockRepositoryInterface;
use Nebula\CrudFixture\Model\CmsBlock;
use Nebula\CrudFixture\Model\DataProvider\CmsBlockFormDataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class CmsBlockFormDataProviderTest extends TestCase
{
    private CmsBlockRepositoryInterface&MockObject $repository;
    private CmsBlockFormDataProvider $provider;

    protected function setUp(): void
    {
        $this->repository = $this->createMock(CmsBlockRepositoryInterface::class);
        $this->provider = new CmsBlockFormDataProvider($this->repository);
    }

    public function testNewFormHasNoData(): void
    {
        $this->repository->expects($this->never())->method('getById');

        $this->assertSame([], $this->provider->getData([]));
    }

    public function testEditFormLoadsTheEntityById(): void
    {
        $cmsBlock = $this->createStub(CmsBlock::class);
        $cmsBlock->method('getData')->willReturn(['title' => 'Hero']);
        $this->repository->expects($this->once())->method('getById')->with(7)->willReturn($cmsBlock);

        $this->assertSame(['title' => 'Hero'], $this->provider->getData([], ['entityId' => '7']));
    }

    public function testMissingEntityGivesAnEmptyForm(): void
    {
        $this->repository->expects($this->once())->method('getById')->willThrowException(new NoSuchEntityException());

        $this->assertSame([], $this->provider->getData([], ['entityId' => 99]));
    }
}
