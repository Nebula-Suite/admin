<?php

declare(strict_types=1);

namespace Nebula\Grid\Test\Integration;

use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Nebula\Grid\Api\V1\Data\GridViewInterface;
use Nebula\Grid\Api\V1\GridViewRepositoryInterface;

/**
 * @magentoDbIsolation enabled
 */
class GridViewRepositoryTest extends TestCase
{
    private GridViewRepositoryInterface $repository;

    protected function setUp(): void
    {
        $om = Bootstrap::getObjectManager();
        $this->repository = $om->get(GridViewRepositoryInterface::class);
    }

    public function testSaveGetListDelete(): void
    {
        $om = Bootstrap::getObjectManager();
        $view = $om->create(GridViewInterface::class);
        $view->setAdminUserId(1)->setGridId('cms_block_listing')->setName('Active')
            ->setIsDefault(true)->setConfig('{"filters":{"is_active":"1"}}')->setSortOrder(0);
        $saved = $this->repository->save($view);
        self::assertNotNull($saved->getViewId());

        $list = $this->repository->getListForUser(1, 'cms_block_listing');
        self::assertCount(1, $list);
        self::assertSame('Active', $list[0]->getName());
        self::assertTrue($list[0]->getIsDefault());

        // Cross-user isolation.
        self::assertCount(0, $this->repository->getListForUser(2, 'cms_block_listing'));

        $byId = $this->repository->getById((int) $saved->getViewId());
        self::assertSame('Active', $byId->getName());
        self::assertSame('cms_block_listing', $byId->getGridId());

        $this->repository->deleteById((int) $saved->getViewId());
        self::assertCount(0, $this->repository->getListForUser(1, 'cms_block_listing'));
    }

    public function testGetByIdThrowsForMissingView(): void
    {
        $this->expectException(\Magento\Framework\Exception\NoSuchEntityException::class);
        $this->repository->getById(999999999);
    }
}
