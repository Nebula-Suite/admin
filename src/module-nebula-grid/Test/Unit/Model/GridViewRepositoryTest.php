<?php

declare(strict_types=1);

namespace Nebula\Grid\Test\Unit\Model;

use Magento\Framework\DB\Adapter\DuplicateException;
use Magento\Framework\Exception\AlreadyExistsException;
use Magento\Framework\Exception\CouldNotSaveException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Nebula\Grid\Model\GridView;
use Nebula\Grid\Model\GridViewFactory;
use Nebula\Grid\Model\GridViewRepository;
use Nebula\Grid\Model\ResourceModel\GridView as GridViewResource;
use Nebula\Grid\Model\ResourceModel\GridView\CollectionFactory;

/**
 * FIX 4: the unique (admin_user_id, grid_id, name) constraint must surface to the
 * client as a friendly, name-bearing message — never the raw SQLSTATE / constraint-name
 * text a DuplicateException (or, should a resource layer ever pre-check it,
 * AlreadyExistsException) carries. Every other failure keeps the existing generic
 * "Could not save the view: %1" message.
 */
class GridViewRepositoryTest extends TestCase
{
    public function testSaveWrapsDuplicateExceptionWithAFriendlyNameBearingMessage(): void
    {
        $view = $this->makeView('Active only');

        $resource = $this->createStub(GridViewResource::class);
        $resource->method('save')->willThrowException(new DuplicateException(
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry "
            . "'1-cms_block_listing-Active only' for key 'NEBULA_GRID_VIEW_USER_GRID_NAME'"
        ));

        $repository = $this->makeRepository($resource);

        try {
            $repository->save($view);
            $this->fail('Expected a CouldNotSaveException.');
        } catch (CouldNotSaveException $e) {
            $this->assertStringContainsString('Active only', $e->getMessage());
            $this->assertStringNotContainsString('SQLSTATE', $e->getMessage());
            $this->assertStringNotContainsString('NEBULA_GRID_VIEW_USER_GRID_NAME', $e->getMessage());
        }
    }

    public function testSaveWrapsAlreadyExistsExceptionWithAFriendlyNameBearingMessageToo(): void
    {
        $view = $this->makeView('Active only');

        $resource = $this->createStub(GridViewResource::class);
        $resource->method('save')->willThrowException(
            new AlreadyExistsException(__('Unique constraint violation found'))
        );

        $repository = $this->makeRepository($resource);

        try {
            $repository->save($view);
            $this->fail('Expected a CouldNotSaveException.');
        } catch (CouldNotSaveException $e) {
            $this->assertStringContainsString('Active only', $e->getMessage());
            $this->assertStringNotContainsString('Unique constraint violation found', $e->getMessage());
        }
    }

    public function testSaveKeepsTheGenericMessageForNonDuplicateFailures(): void
    {
        $view = $this->makeView('Active only');

        $resource = $this->createStub(GridViewResource::class);
        $resource->method('save')->willThrowException(new \RuntimeException('connection refused'));

        $repository = $this->makeRepository($resource);

        try {
            $repository->save($view);
            $this->fail('Expected a CouldNotSaveException.');
        } catch (CouldNotSaveException $e) {
            $this->assertStringContainsString('connection refused', $e->getMessage());
        }
    }

    public function testSaveReturnsTheViewWhenTheResourceSucceeds(): void
    {
        $view = $this->makeView('Active only');

        $resource = $this->createMock(GridViewResource::class);
        $resource->expects($this->once())->method('save')->with($view);

        $repository = $this->makeRepository($resource);

        $this->assertSame($view, $repository->save($view));
    }

    private function makeView(string $name): GridView&MockObject
    {
        // Must be the concrete Model, not the GridViewInterface: the resource's
        // real save(AbstractModel $object) signature (inherited from AbstractDb)
        // rejects a plain interface mock with a TypeError before our mock's
        // stubbed body ever runs.
        $view = $this->createMock(GridView::class);
        $view->method('getName')->willReturn($name);

        return $view;
    }

    private function makeRepository(GridViewResource $resource): GridViewRepository
    {
        return new GridViewRepository(
            $resource,
            $this->createStub(GridViewFactory::class),
            $this->createStub(CollectionFactory::class),
        );
    }
}
