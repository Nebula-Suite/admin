<?php

declare(strict_types=1);

namespace Nebula\Roles\Test\Unit\Plugin;

use Magento\Authorization\Model\UserContextInterface;
use Magento\Backend\Model\View\Result\Redirect;
use Magento\Backend\Model\View\Result\RedirectFactory;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Controller\Adminhtml\Product\Action\Attribute\Save as MassAttributeSave;
use Magento\Catalog\Controller\Adminhtml\Product\Save;
use Magento\Catalog\Model\Product;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\InventoryCatalogAdminUi\Controller\Adminhtml\Source\BulkAssignPost;
use Magento\InventoryImportExport\Model\Import\Sources;
use Nebula\Roles\Model\PostedStock;
use Nebula\Roles\Plugin\ProtectProductStock;
use Nebula\Roles\Plugin\ProtectStockSourcesImport;
use Nebula\Roles\Plugin\RequireInventoryPermission;
use PHPUnit\Framework\TestCase;

/**
 * Who the inventory plugins stop, and who passes.
 */
class InventoryPermissionPluginsTest extends TestCase
{
    public function testSaveWithoutThePermissionIsRefusedOnlyWhenStockChanges(): void
    {
        self::assertInstanceOf(Redirect::class, $this->saveProduct(false, true));
        self::assertSame('saved', $this->saveProduct(false, false, keeps: 1));
        self::assertSame('saved', $this->saveProduct(true, true));
    }

    public function testBulkSourceActionNeedsThePermission(): void
    {
        $action = $this->createStub(BulkAssignPost::class);

        self::assertInstanceOf(Redirect::class, $this->bulk(false)->aroundExecute($action, static fn () => 'done'));
        self::assertSame('done', $this->bulk(true)->aroundExecute($action, static fn () => 'done'));
    }

    public function testMassUpdateNeedsThePermissionOnlyForInventory(): void
    {
        $run = function (array $params): mixed {
            $request = $this->createStub(Http::class);
            $request->method('getParam')->willReturnCallback(static fn ($key) => $params[$key] ?? null);
            $action = $this->createStub(MassAttributeSave::class);
            $action->method('getRequest')->willReturn($request);

            return $this->bulk(false)->aroundExecute($action, static fn () => 'done');
        };

        self::assertSame('done', $run(['attributes' => ['name' => 'x']]));
        self::assertInstanceOf(Redirect::class, $run(['inventory' => ['qty' => '1']]));
    }

    public function testStockSourcesImportRowsNeedThePermission(): void
    {
        $sources = $this->createMock(Sources::class);
        $sources->expects(self::once())->method('addRowError');

        self::assertFalse((new ProtectStockSourcesImport($this->authorization(false)))->afterValidateRow($sources, true, [], 1));
        self::assertTrue((new ProtectStockSourcesImport($this->authorization(true)))->afterValidateRow($sources, true, [], 1));
    }

    /**
     * @param bool $allowed
     * @param bool $changesStock
     * @param int $keeps how often the stored stock is put back
     * @return mixed
     */
    private function saveProduct(bool $allowed, bool $changesStock, int $keeps = 0): mixed
    {
        $user = $this->createStub(UserContextInterface::class);
        $user->method('getUserId')->willReturn(1);
        $repository = $this->createStub(ProductRepositoryInterface::class);
        $repository->method('getById')->willReturn($this->createStub(Product::class));
        $request = $this->createStub(Http::class);
        $request->method('getParam')->willReturnCallback(static fn ($key) => $key === 'id' ? '3' : null);
        $posted = $this->createMock(PostedStock::class);
        $posted->method('changesStock')->willReturn($changesStock);
        $posted->expects(self::exactly($keeps))->method('keepStored');
        $save = $this->createStub(Save::class);
        $save->method('getRequest')->willReturn($request);

        return (new ProtectProductStock(
            $this->authorization($allowed),
            $user,
            $repository,
            $posted,
            $this->createStub(ManagerInterface::class),
            $this->redirects()
        ))->aroundExecute($save, static fn () => 'saved');
    }

    /**
     * @param bool $allowed
     * @return RequireInventoryPermission
     */
    private function bulk(bool $allowed): RequireInventoryPermission
    {
        return new RequireInventoryPermission(
            $this->authorization($allowed),
            $this->createStub(ManagerInterface::class),
            $this->redirects()
        );
    }

    /**
     * @param bool $allowed
     * @return AuthorizationInterface
     */
    private function authorization(bool $allowed): AuthorizationInterface
    {
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn($allowed);

        return $authorization;
    }

    /**
     * @return RedirectFactory
     */
    private function redirects(): RedirectFactory
    {
        $redirect = $this->createStub(Redirect::class);
        $redirect->method('setPath')->willReturnSelf();
        $factory = $this->createStub(RedirectFactory::class);
        $factory->method('create')->willReturn($redirect);

        return $factory;
    }
}
