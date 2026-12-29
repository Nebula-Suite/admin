<?php

declare(strict_types=1);

namespace Nebula\Media\Test\Unit\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use PHPUnit\Framework\TestCase;
use Nebula\Media\Model\ResourceModel\PathAlias;

/**
 * Chain resolution, which is the only part of {@see PathAlias} that can be subtly wrong.
 *
 * Move a file twice and there are two rows, A -> B and B -> C. A reference to A must resolve to C.
 * Resolving to B would mean the second move silently broke everything the first one fixed, and the
 * symptom would appear only for references old enough to predate both moves — the ones least
 * likely to be tested and most likely to be forgotten.
 */
class PathAliasChainTest extends TestCase
{
    /**
     * @param array<string, string> $rows old path => new path
     */
    private function alias(array $rows): PathAlias
    {
        $byHash = [];
        foreach ($rows as $old => $new) {
            $byHash[hash('sha256', (string) $old)] = $new;
        }

        $select = $this->createMock(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('limit')->willReturnSelf();

        // The hash the caller asked for is the only thing that decides the answer, so capture it
        // off the where() call rather than trying to model SQL.
        $asked = null;
        $select->method('where')->willReturnCallback(
            function (string $condition, $value) use ($select, &$asked) {
                $asked = (string) $value;

                return $select;
            }
        );

        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        // A regular closure, not an arrow function: `fn()` captures by VALUE at definition time,
        // so it would close over $asked while it is still null and every lookup would miss.
        $connection->method('fetchOne')->willReturnCallback(
            function () use ($byHash, &$asked) {
                return $byHash[$asked] ?? '';
            }
        );

        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);

        return new PathAlias($resource);
    }

    public function testAPathThatNeverMovedResolvesToNull(): void
    {
        $this->assertNull($this->alias([])->resolve('wysiwyg/logo.png'));
    }

    public function testASingleMoveResolves(): void
    {
        $alias = $this->alias(['wysiwyg/logo.png' => 'wysiwyg/brand/logo.png']);

        $this->assertSame('wysiwyg/brand/logo.png', $alias->resolve('wysiwyg/logo.png'));
    }

    /**
     * The whole reason the class walks rather than looks up once.
     */
    public function testAChainResolvesToTheEndNotTheNextHop(): void
    {
        $alias = $this->alias([
            'wysiwyg/a.png' => 'wysiwyg/b.png',
            'wysiwyg/b.png' => 'wysiwyg/c.png',
            'wysiwyg/c.png' => 'wysiwyg/d.png',
        ]);

        $this->assertSame('wysiwyg/d.png', $alias->resolve('wysiwyg/a.png'));
        $this->assertSame('wysiwyg/d.png', $alias->resolve('wysiwyg/b.png'));
    }

    /**
     * A file moved away and back leaves rows that point at each other. Terminating matters more
     * than the answer here: an infinite walk in a resolver called from a 404 handler is a way to
     * take a site down with a request for a missing image.
     */
    public function testACycleTerminates(): void
    {
        $alias = $this->alias([
            'wysiwyg/a.png' => 'wysiwyg/b.png',
            'wysiwyg/b.png' => 'wysiwyg/a.png',
        ]);

        $resolved = $alias->resolve('wysiwyg/a.png');

        $this->assertContains($resolved, ['wysiwyg/a.png', 'wysiwyg/b.png']);
    }

    /**
     * A pathological history must not walk forever either, even without a cycle.
     */
    public function testAnAbsurdlyLongChainStopsRatherThanWalkingForever(): void
    {
        $rows = [];
        for ($i = 0; $i < 200; $i++) {
            $rows['wysiwyg/step-' . $i . '.png'] = 'wysiwyg/step-' . ($i + 1) . '.png';
        }

        $this->assertNotNull($this->alias($rows)->resolve('wysiwyg/step-0.png'));
    }

    /**
     * Recording nonsense must be a no-op rather than a row that resolves a path to itself, which
     * would be a one-hop cycle in every later walk.
     */
    public function testRecordingAPathOntoItselfIsIgnored(): void
    {
        $resource = $this->createMock(ResourceConnection::class);
        $connection = $this->createMock(AdapterInterface::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);

        $connection->expects($this->never())->method('insertOnDuplicate');

        $alias = new PathAlias($resource);
        $alias->record('wysiwyg/a.png', 'wysiwyg/a.png');
        $alias->record('', 'wysiwyg/a.png');
        $alias->record('wysiwyg/a.png', '');
    }

    public function testForgettingWalksBackThroughTheChainAndDeletesEveryHop(): void
    {
        $alias = $this->forgetting(
            [
                [self::row(2, 'wysiwyg/b.png', 'wysiwyg/c.png')],
                [self::row(1, 'wysiwyg/a.png', 'wysiwyg/b.png')],
                // Closes a cycle and is already listed.
                [self::row(2, 'wysiwyg/b.png', 'wysiwyg/a.png')],
            ],
            [],
            [2, 1]
        );

        $alias->forget(['wysiwyg/c.png']);
    }

    public function testForgettingLeavesAPathThatDiffersOnlyInCaseAtEveryHop(): void
    {
        $alias = $this->forgetting(
            [
                [
                    self::row(1, 'wysiwyg/b.png', 'wysiwyg/c.png'),
                    self::row(2, 'wysiwyg/x.png', 'wysiwyg/C.png'),
                ],
                [self::row(3, 'wysiwyg/y.png', 'wysiwyg/B.png')],
            ],
            [],
            [1]
        );

        $alias->forget(['wysiwyg/c.png']);
    }

    public function testForgettingKeepsTheRowsThatLedToATrashedFileAtTheSamePath(): void
    {
        $alias = $this->forgetting(
            [
                [
                    self::row(1, 'wysiwyg/a.png', 'wysiwyg/b.png', 100),
                    self::row(2, 'wysiwyg/new.png', 'wysiwyg/b.png', 300),
                ],
                [],
            ],
            [hash('sha256', 'wysiwyg/b.png') => '200'],
            [2]
        );

        $alias->forget(['wysiwyg/b.png']);
    }

    /**
     * @param array<int, array<int, array<string, int|string>>> $hops Alias rows found per hop.
     * @param array<string, string> $trashed Last deletion time per path hash.
     * @param int[] $deleted
     */
    private function forgetting(array $hops, array $trashed, array $deleted): PathAlias
    {
        $select = $this->createMock(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $select->method('group')->willReturnSelf();

        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchAll')->willReturnOnConsecutiveCalls(...$hops);
        $connection->method('fetchPairs')->willReturn($trashed);
        $connection->expects($this->once())
            ->method('delete')
            ->with(PathAlias::TABLE, ['entity_id IN (?)' => $deleted]);

        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);

        return new PathAlias($resource);
    }

    /**
     * @return array<string, int|string>
     */
    private static function row(int $id, string $oldPath, string $newPath, int $createdAt = 100): array
    {
        return ['entity_id' => $id, 'old_path' => $oldPath, 'new_path' => $newPath, 'created_at' => $createdAt];
    }
}
