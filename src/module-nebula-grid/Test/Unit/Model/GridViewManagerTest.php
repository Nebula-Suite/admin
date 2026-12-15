<?php

declare(strict_types=1);

namespace Nebula\Grid\Test\Unit\Model;

use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\User\Model\User;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Nebula\Grid\Api\V1\Data\GridViewInterface;
use Nebula\Grid\Api\V1\Data\GridViewInterfaceFactory;
use Nebula\Grid\Api\V1\GridViewRepositoryInterface;
use Nebula\Grid\Model\GridViewManager;
use Nebula\Grid\Model\ResourceModel\GridView as GridViewResource;
use Nebula\Component\Test\Unit\Double\AdminAuthSession;

class GridViewManagerTest extends TestCase
{
    // =========================================================================
    // currentUserId()
    // =========================================================================

    public function testCurrentUserIdReturnsSessionUserId(): void
    {
        $manager = $this->makeManager($this->createStub(GridViewRepositoryInterface::class), sessionUserId: 7);

        $this->assertSame(7, $manager->currentUserId());
    }

    public function testCurrentUserIdThrowsWhenNoUserInSession(): void
    {
        $manager = $this->makeManager($this->createStub(GridViewRepositoryInterface::class), sessionUserId: null);

        $this->expectException(LocalizedException::class);
        $manager->currentUserId();
    }

    // =========================================================================
    // saveForCurrentUser()
    // =========================================================================

    public function testSaveForCurrentUserSetsAdminUserIdToSessionUserOnCreate(): void
    {
        $newView = $this->createMock(GridViewInterface::class);
        $newView->expects($this->once())->method('setAdminUserId')->with(7);
        $newView->expects($this->once())->method('setGridId')->with('cms_block_listing');
        $newView->expects($this->once())->method('setName')->with('My View');
        $newView->expects($this->once())->method('setConfig')->with('{}');

        $factory = $this->createMock(GridViewInterfaceFactory::class);
        $factory->expects($this->once())->method('create')->willReturn($newView);

        $repo = $this->createMock(GridViewRepositoryInterface::class);
        $repo->expects($this->once())->method('save')->with($newView)->willReturnArgument(0);

        $manager = $this->makeManager($repo, sessionUserId: 7, viewFactory: $factory);

        $result = $manager->saveForCurrentUser('cms_block_listing', 'My View', '{}', null);

        $this->assertSame($newView, $result);
    }

    public function testSaveForCurrentUserUpdatesOwnedExistingView(): void
    {
        $owned = $this->makeView(adminUserId: 7, viewId: 5);
        $owned->expects($this->once())->method('setAdminUserId')->with(7);
        $owned->expects($this->once())->method('setName')->with('Renamed');

        $repo = $this->createMock(GridViewRepositoryInterface::class);
        $repo->method('getById')->with(5)->willReturn($owned);
        $repo->expects($this->once())->method('save')->with($owned)->willReturnArgument(0);

        $manager = $this->makeManager($repo, sessionUserId: 7);

        $result = $manager->saveForCurrentUser('g', 'Renamed', '{}', 5);

        $this->assertSame($owned, $result);
    }

    public function testUpdatingForeignViewIsRejected(): void
    {
        $foreign = $this->makeView(adminUserId: 99, viewId: 5);
        $repo = $this->createMock(GridViewRepositoryInterface::class);
        $repo->method('getById')->with(5)->willReturn($foreign);
        $manager = $this->makeManager($repo, sessionUserId: 7);

        $this->expectException(\Magento\Framework\Exception\LocalizedException::class);
        $manager->saveForCurrentUser('g', 'n', '{}', 5);
    }

    public function testUpdatingForeignViewNeverSaves(): void
    {
        $foreign = $this->makeView(adminUserId: 99, viewId: 5);
        $repo = $this->createMock(GridViewRepositoryInterface::class);
        $repo->method('getById')->with(5)->willReturn($foreign);
        $repo->expects($this->never())->method('save');

        $manager = $this->makeManager($repo, sessionUserId: 7);

        $this->expectException(LocalizedException::class);
        $manager->saveForCurrentUser('g', 'n', '{}', 5);
    }

    // =========================================================================
    // saveForCurrentUser() — server-side name guard (spec §7): required,
    // trimmed, length-capped (<=255). A direct POST bypassing the client-side
    // block must not be able to persist an empty/whitespace/over-long name.
    // =========================================================================

    public function testSaveForCurrentUserRejectsEmptyName(): void
    {
        $repo = $this->createMock(GridViewRepositoryInterface::class);
        $repo->expects($this->never())->method('save');

        $manager = $this->makeManager($repo, sessionUserId: 7);

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('View name is required.');
        $manager->saveForCurrentUser('g', '', '{}', null);
    }

    public function testSaveForCurrentUserRejectsWhitespaceOnlyName(): void
    {
        $repo = $this->createMock(GridViewRepositoryInterface::class);
        $repo->expects($this->never())->method('save');

        $manager = $this->makeManager($repo, sessionUserId: 7);

        $this->expectException(LocalizedException::class);
        $manager->saveForCurrentUser('g', "  \t\n  ", '{}', null);
    }

    public function testSaveForCurrentUserTruncatesOverlongNameTo255Chars(): void
    {
        $newView = $this->createMock(GridViewInterface::class);
        $newView->expects($this->once())->method('setName')->with(str_repeat('a', 255));

        $factory = $this->createStub(GridViewInterfaceFactory::class);
        $factory->method('create')->willReturn($newView);

        $repo = $this->createMock(GridViewRepositoryInterface::class);
        $repo->expects($this->once())->method('save')->with($newView)->willReturnArgument(0);

        $manager = $this->makeManager($repo, sessionUserId: 7, viewFactory: $factory);

        $result = $manager->saveForCurrentUser('g', str_repeat('a', 300), '{}', null);

        $this->assertSame($newView, $result);
    }

    // =========================================================================
    // setDefault()
    // =========================================================================

    public function testSetDefaultOnForeignViewThrows(): void
    {
        $foreign = $this->makeView(adminUserId: 99, viewId: 5);
        $repo = $this->createMock(GridViewRepositoryInterface::class);
        $repo->method('getById')->with(5)->willReturn($foreign);
        $repo->expects($this->never())->method('getListForUser');
        $repo->expects($this->never())->method('save');

        $manager = $this->makeManager($repo, sessionUserId: 7);

        $this->expectException(LocalizedException::class);
        $manager->setDefault(5);
    }

    public function testSetDefaultUnsetsOthersAndSetsTarget(): void
    {
        $target = $this->makeView(adminUserId: 7, viewId: 3, gridId: 'g', isDefault: false);
        $target->expects($this->once())->method('setIsDefault')->with(true);

        $viewA = $this->makeView(adminUserId: 7, viewId: 1, gridId: 'g', isDefault: true);
        $viewA->expects($this->once())->method('setIsDefault')->with(false);

        $viewB = $this->makeView(adminUserId: 7, viewId: 2, gridId: 'g', isDefault: false);
        $viewB->expects($this->never())->method('setIsDefault');

        $repo = $this->createMock(GridViewRepositoryInterface::class);
        $repo->method('getById')->with(3)->willReturn($target);
        $repo->method('getListForUser')->with(7, 'g')->willReturn([$viewA, $viewB, $target]);

        $saveSequence = [];
        $repo->expects($this->exactly(2))
            ->method('save')
            ->willReturnCallback(function (GridViewInterface $view) use (&$saveSequence) {
                $saveSequence[] = $view->getViewId();
                return $view;
            });

        $manager = $this->makeManager($repo, sessionUserId: 7);
        $manager->setDefault(3);

        $this->assertSame([1, 3], $saveSequence, 'the prior default must be unset before the target is set');
    }

    public function testSetDefaultWrapsWritesInATransaction(): void
    {
        $target = $this->makeView(adminUserId: 7, viewId: 3, gridId: 'g');

        $repo = $this->createMock(GridViewRepositoryInterface::class);
        $repo->method('getById')->with(3)->willReturn($target);
        $repo->method('getListForUser')->willReturn([$target]);
        $repo->method('save')->willReturnArgument(0);

        $connection = $this->createMock(AdapterInterface::class);
        $connection->expects($this->once())->method('beginTransaction');
        $connection->expects($this->once())->method('commit');
        $connection->expects($this->never())->method('rollBack');

        $manager = $this->makeManager($repo, sessionUserId: 7, connection: $connection);
        $manager->setDefault(3);

        $this->assertTrue(true, 'reached without exception; transaction expectations verified on teardown');
    }

    // =========================================================================
    // deleteForCurrentUser()
    // =========================================================================

    public function testDeleteForCurrentUserRejectsForeignView(): void
    {
        $foreign = $this->makeView(adminUserId: 99, viewId: 5);
        $repo = $this->createMock(GridViewRepositoryInterface::class);
        $repo->method('getById')->with(5)->willReturn($foreign);
        $repo->expects($this->never())->method('deleteById');

        $manager = $this->makeManager($repo, sessionUserId: 7);

        $this->expectException(LocalizedException::class);
        $manager->deleteForCurrentUser(5);
    }

    public function testDeleteForCurrentUserDeletesOwnedView(): void
    {
        $owned = $this->makeView(adminUserId: 7, viewId: 5);
        $repo = $this->createMock(GridViewRepositoryInterface::class);
        $repo->method('getById')->with(5)->willReturn($owned);
        $repo->expects($this->once())->method('deleteById')->with(5);

        $manager = $this->makeManager($repo, sessionUserId: 7);
        $manager->deleteForCurrentUser(5);
    }

    // =========================================================================
    // Enumeration oracle — a NONEXISTENT view_id must be indistinguishable from a
    // FOREIGN one. The repository raises NoSuchEntityException (which echoes the id)
    // for a missing id; every ownership-checked entry point must collapse that into
    // the same generic LocalizedException('View not found.') a foreign view raises,
    // so the exception TYPE alone can't tell "doesn't exist" from "isn't yours".
    // (NoSuchEntityException extends LocalizedException, so these tests assert the
    // precise class, not just `instanceof LocalizedException`.)
    // =========================================================================

    public function testSetDefaultOnMissingViewSurfacesAsLocalizedNotNoSuchEntity(): void
    {
        $repo = $this->createMock(GridViewRepositoryInterface::class);
        $repo->method('getById')->with(999999)->willThrowException(
            new NoSuchEntityException(__('The view with id "999999" does not exist.'))
        );
        $repo->expects($this->never())->method('save');

        $manager = $this->makeManager($repo, sessionUserId: 7);

        $this->assertMissingViewHiddenAsLocalized(static fn () => $manager->setDefault(999999));
    }

    public function testSaveForCurrentUserOnMissingViewSurfacesAsLocalizedNotNoSuchEntity(): void
    {
        $repo = $this->createMock(GridViewRepositoryInterface::class);
        $repo->method('getById')->with(999999)->willThrowException(
            new NoSuchEntityException(__('The view with id "999999" does not exist.'))
        );
        $repo->expects($this->never())->method('save');

        $manager = $this->makeManager($repo, sessionUserId: 7);

        $this->assertMissingViewHiddenAsLocalized(
            static fn () => $manager->saveForCurrentUser('g', 'n', '{}', 999999)
        );
    }

    public function testDeleteForCurrentUserOnMissingViewSurfacesAsLocalizedNotNoSuchEntity(): void
    {
        $repo = $this->createMock(GridViewRepositoryInterface::class);
        $repo->method('getById')->with(999999)->willThrowException(
            new NoSuchEntityException(__('The view with id "999999" does not exist.'))
        );
        $repo->expects($this->never())->method('deleteById');

        $manager = $this->makeManager($repo, sessionUserId: 7);

        $this->assertMissingViewHiddenAsLocalized(static fn () => $manager->deleteForCurrentUser(999999));
    }

    // =========================================================================
    // normalizeConfig() / getConfigArray()
    // =========================================================================

    public function testNormalizeConfigStripsCoercesAndDropsInOnePass(): void
    {
        $manager = $this->makeManager($this->createStub(GridViewRepositoryInterface::class));

        $json = '{"filters":{"sku":"abc","5":"drop-me","tags":["x"]},'
            . '"sort":{"field":"name","direction":"weird"},'
            . '"pageSize":20,"hiddenColumns":["a",2,"b"],"unknownKey":"gone"}';

        $this->assertSame(
            '{"filters":{"sku":"abc"},"sort":{"field":"name","direction":"asc"},"pageSize":20,"hiddenColumns":["a","b"]}',
            $manager->normalizeConfig($json)
        );
    }

    public function testNormalizeConfigDropsUnknownTopLevelKeys(): void
    {
        $manager = $this->makeManager($this->createStub(GridViewRepositoryInterface::class));

        $this->assertSame(
            '{"filters":{"sku":"abc"}}',
            $manager->normalizeConfig('{"filters":{"sku":"abc"},"bogus":"x","another":123}')
        );
    }

    public function testNormalizeConfigDropsNonStringFilterKeys(): void
    {
        $manager = $this->makeManager($this->createStub(GridViewRepositoryInterface::class));

        $this->assertSame(
            '{"filters":{"sku":"abc"}}',
            $manager->normalizeConfig('{"filters":{"0":"numeric-key","sku":"abc"}}')
        );
    }

    public function testNormalizeConfigDropsNonScalarFilterValues(): void
    {
        $manager = $this->makeManager($this->createStub(GridViewRepositoryInterface::class));

        $this->assertSame(
            '{"filters":{"sku":"abc"}}',
            $manager->normalizeConfig('{"filters":{"sku":"abc","tags":["a","b"],"meta":{"x":1},"empty":null}}')
        );
    }

    public function testNormalizeConfigCoercesInvalidDirectionToAsc(): void
    {
        $manager = $this->makeManager($this->createStub(GridViewRepositoryInterface::class));

        $this->assertSame(
            '{"sort":{"field":"name","direction":"asc"}}',
            $manager->normalizeConfig('{"sort":{"field":"name","direction":"sideways"}}')
        );
    }

    public function testNormalizeConfigKeepsValidDescDirection(): void
    {
        $manager = $this->makeManager($this->createStub(GridViewRepositoryInterface::class));

        $this->assertSame(
            '{"sort":{"field":"created_at","direction":"desc"}}',
            $manager->normalizeConfig('{"sort":{"field":"created_at","direction":"desc"}}')
        );
    }

    public function testNormalizeConfigDropsSortWithoutField(): void
    {
        $manager = $this->makeManager($this->createStub(GridViewRepositoryInterface::class));

        $this->assertSame('{}', $manager->normalizeConfig('{"sort":{"direction":"desc"}}'));
    }

    public function testNormalizeConfigKeepsPositiveIntPageSize(): void
    {
        $manager = $this->makeManager($this->createStub(GridViewRepositoryInterface::class));

        $this->assertSame('{"pageSize":25}', $manager->normalizeConfig('{"pageSize":25}'));
    }

    public function testNormalizeConfigDropsNonPositivePageSize(): void
    {
        $manager = $this->makeManager($this->createStub(GridViewRepositoryInterface::class));

        $this->assertSame('{}', $manager->normalizeConfig('{"pageSize":0}'));
    }

    public function testNormalizeConfigDropsNonIntPageSize(): void
    {
        $manager = $this->makeManager($this->createStub(GridViewRepositoryInterface::class));

        $this->assertSame('{}', $manager->normalizeConfig('{"pageSize":"25"}'));
    }

    public function testNormalizeConfigFiltersHiddenColumnsToStringsOnly(): void
    {
        $manager = $this->makeManager($this->createStub(GridViewRepositoryInterface::class));

        $this->assertSame(
            '{"hiddenColumns":["sku","price","status"]}',
            $manager->normalizeConfig('{"hiddenColumns":["sku","price",123,null,"status"]}')
        );
    }

    public function testNormalizeConfigNonDecodableInputBecomesEmptyObject(): void
    {
        $manager = $this->makeManager($this->createMock(GridViewRepositoryInterface::class));

        $this->assertSame('{}', $manager->normalizeConfig('not valid json{{{'));
    }

    public function testNormalizeConfigEmptyStringBecomesEmptyObject(): void
    {
        $manager = $this->makeManager($this->createStub(GridViewRepositoryInterface::class));

        $this->assertSame('{}', $manager->normalizeConfig(''));
    }

    public function testGetConfigArrayReturnsNormalizedPhpArray(): void
    {
        $manager = $this->makeManager($this->createStub(GridViewRepositoryInterface::class));

        $this->assertSame(
            ['filters' => ['sku' => 'abc'], 'pageSize' => 10],
            $manager->getConfigArray('{"filters":{"sku":"abc"},"pageSize":10}')
        );
    }

    // =========================================================================
    // Helpers
    // =========================================================================

    /**
     * Asserts the entry point rejects a nonexistent view with the GENERIC
     * LocalizedException('View not found.') and NOT the id-echoing
     * NoSuchEntityException subclass. The `catch (NoSuchEntityException)` clause is
     * listed first on purpose: since it is a subclass of LocalizedException, PHP would
     * otherwise swallow a leak in the broader clause and the oracle would go undetected.
     */
    private function assertMissingViewHiddenAsLocalized(callable $entryPoint): void
    {
        try {
            $entryPoint();
            $this->fail('Expected LocalizedException for a nonexistent view_id.');
        } catch (NoSuchEntityException $e) {
            $this->fail('Enumeration oracle: nonexistent view_id leaked NoSuchEntityException: ' . $e->getMessage());
        } catch (LocalizedException $e) {
            $this->assertSame('View not found.', $e->getMessage(), 'the message must not echo the requested id');
            $this->assertNotInstanceOf(NoSuchEntityException::class, $e);
        }
    }

    private function makeView(
        int $adminUserId,
        ?int $viewId = null,
        string $gridId = 'g',
        bool $isDefault = false,
    ): GridViewInterface&MockObject {
        $view = $this->createMock(GridViewInterface::class);
        $view->method('getAdminUserId')->willReturn($adminUserId);
        $view->method('getViewId')->willReturn($viewId);
        $view->method('getGridId')->willReturn($gridId);
        $view->method('getIsDefault')->willReturn($isDefault);

        return $view;
    }

    private function makeManager(
        GridViewRepositoryInterface $repository,
        ?int $sessionUserId = 7,
        ?GridViewInterfaceFactory $viewFactory = null,
        ?AdapterInterface $connection = null,
    ): GridViewManager {
        $session = $this->createStub(AdminAuthSession::class);

        if ($sessionUserId === null) {
            $session->method('getUser')->willReturn(null);
        } else {
            $user = $this->createStub(User::class);
            $user->method('getId')->willReturn($sessionUserId);
            $session->method('getUser')->willReturn($user);
        }

        $resource = $this->createStub(GridViewResource::class);
        $resource->method('getConnection')->willReturn($connection ?? $this->createStub(AdapterInterface::class));

        return new GridViewManager(
            $repository,
            $viewFactory ?? $this->createStub(GridViewInterfaceFactory::class),
            $session,
            new Json(),
            $resource,
        );
    }
}
