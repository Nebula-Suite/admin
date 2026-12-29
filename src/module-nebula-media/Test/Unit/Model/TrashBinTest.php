<?php

declare(strict_types=1);

namespace Nebula\Media\Test\Unit\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\Media\Model\ResourceModel\AssetIndex;
use Nebula\Media\Model\ResourceModel\PathAlias;
use Nebula\Media\Model\ResourceModel\Trash;
use Nebula\Media\Model\TrashBin;
use RuntimeException;

/**
 * The guarantees that make a trash worth having, rather than a slower delete.
 *
 * All of these are about NOT losing something. A trash that overwrites on restore, or forgets a
 * file it failed to move, is worse than a plain delete: it is a plain delete that a merchant has
 * been told is safe.
 */
class TrashBinTest extends TestCase
{
    private const BATCH = '20260813120000ab';

    /** @var WriteInterface&\PHPUnit\Framework\MockObject\MockObject */
    private $media;

    /** @var Trash&\PHPUnit\Framework\MockObject\MockObject */
    private $trash;

    /** @var PathAlias&\PHPUnit\Framework\MockObject\MockObject */
    private $pathAlias;

    private TrashBin $bin;

    protected function setUp(): void
    {
        $this->media = $this->createMock(WriteInterface::class);
        $this->media->method('stat')->willReturn(['size' => 1234]);

        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->method('getDirectoryWrite')->willReturn($this->media);

        $this->trash = $this->createMock(Trash::class);

        $this->pathAlias = $this->createMock(PathAlias::class);

        $this->bin = new TrashBin(
            $filesystem,
            $this->trash,
            $this->createMock(AssetIndex::class),
            $this->pathAlias,
            $this->createMock(LoggerInterface::class)
        );
    }

    /**
     * The trashed copy keeps the library's shape under the batch folder, so a human with `mv` can
     * put things back if the ledger is ever lost.
     */
    public function testTheTrashedPathMirrorsTheOriginal(): void
    {
        $this->media->expects($this->once())
            ->method('renameFile')
            ->with(
                'wysiwyg/womens/a.jpg',
                'nebula/trash/' . self::BATCH . '/wysiwyg/womens/a.jpg'
            );

        $this->trash->expects($this->once())
            ->method('record')
            ->with($this->callback(static function (array $rows): bool {
                return count($rows) === 1
                    && $rows[0]['original_path'] === 'wysiwyg/womens/a.jpg'
                    && $rows[0]['retention_days'] > 0;
            }));

        $this->assertSame(1, $this->bin->trash(['wysiwyg/womens/a.jpg'], self::BATCH));
    }

    /**
     * A file that could not be moved must not get a ledger row. A row without bytes offers a
     * restore that silently does nothing, which is the worst of both outcomes.
     */
    public function testAFileThatCouldNotBeMovedIsNotRecordedAsTrashed(): void
    {
        $this->media->method('renameFile')->willThrowException(new RuntimeException('permission denied'));

        $this->trash->expects($this->once())
            ->method('record')
            ->with([]);

        $this->assertSame(0, $this->bin->trash(['wysiwyg/a.jpg'], self::BATCH));
    }

    /**
     * One failure must not strand the files that already moved: they are recorded and restorable.
     */
    public function testOneFailureDoesNotDiscardTheRestOfTheBatch(): void
    {
        $this->media->method('renameFile')->willReturnCallback(
            static function (string $from): void {
                if (str_contains($from, 'bad')) {
                    throw new RuntimeException('permission denied');
                }
            }
        );

        $this->trash->expects($this->once())
            ->method('record')
            ->with($this->callback(static fn (array $rows): bool => count($rows) === 2));

        $this->assertSame(2, $this->bin->trash(['wysiwyg/a.jpg', 'wysiwyg/bad.jpg', 'wysiwyg/b.jpg'], self::BATCH));
    }

    /**
     * THE ONE THAT MATTERS. Something else may occupy the old path by the time a restore runs —
     * an upload, or a file moved there since. Overwriting it would make restore destructive, which
     * is the exact property the trash exists to provide.
     */
    public function testRestoreRefusesToOverwriteWhateverNowOccupiesThePath(): void
    {
        $this->trash->method('getBatch')->willReturn([
            ['entity_id' => 1, 'original_path' => 'wysiwyg/a.jpg', 'trash_path' => 'nebula/trash/x/wysiwyg/a.jpg'],
        ]);

        $this->media->method('isExist')->willReturnCallback(
            static fn (string $path): bool => $path === 'wysiwyg/a.jpg'
        );

        $this->media->expects($this->never())->method('renameFile');
        // The row stays, so the merchant can free the path and try again.
        $this->trash->expects($this->once())->method('forget')->with([]);

        $result = $this->bin->restore(self::BATCH);

        $this->assertSame(0, $result['restored']);
        $this->assertSame(['wysiwyg/a.jpg'], $result['blocked']);
    }

    /**
     * A ledger row whose bytes are gone is a lie, and reporting it restored would be a worse one.
     */
    public function testARowWhoseBytesAreMissingIsBlockedNotCountedAsRestored(): void
    {
        $this->trash->method('getBatch')->willReturn([
            ['entity_id' => 1, 'original_path' => 'wysiwyg/a.jpg', 'trash_path' => 'nebula/trash/x/wysiwyg/a.jpg'],
        ]);

        $this->media->method('isExist')->willReturn(false);
        $this->media->expects($this->never())->method('renameFile');

        $result = $this->bin->restore(self::BATCH);

        $this->assertSame(0, $result['restored']);
        $this->assertSame(['wysiwyg/a.jpg'], $result['blocked']);
    }

    public function testRestoringAnUnknownBatchSaysSoRatherThanReportingSuccess(): void
    {
        $this->trash->method('getBatch')->willReturn([]);

        $this->expectException(LocalizedException::class);

        $this->bin->restore('does-not-exist');
    }

    public function testARestoredRowIsForgottenSoItCannotBeRestoredTwice(): void
    {
        $this->trash->method('getBatch')->willReturn([
            ['entity_id' => 7, 'original_path' => 'wysiwyg/a.jpg', 'trash_path' => 'nebula/trash/x/wysiwyg/a.jpg'],
        ]);

        $this->media->method('isExist')->willReturnCallback(
            static fn (string $path): bool => str_starts_with($path, 'nebula/trash/')
        );

        $this->trash->expects($this->once())->method('forget')->with([7]);

        $this->assertSame(1, $this->bin->restore(self::BATCH)['restored']);
    }

    public function testPurgingForgetsTheAliasesRecordedBeforeTheDeletion(): void
    {
        $this->trash->method('getExpired')->willReturn([$this->expiredEntry()]);

        $calls = [];
        $this->trash->method('forget')->willReturnCallback(static function () use (&$calls): void {
            $calls[] = 'ledger';
        });
        $this->pathAlias->expects($this->once())
            ->method('forget')
            ->with(['wysiwyg/a.jpg'], 1700000000)
            ->willReturnCallback(static function () use (&$calls): void {
                $calls[] = 'aliases';
            });

        $this->bin->purgeExpired();

        $this->assertSame(['ledger', 'aliases'], $calls);
    }

    public function testAFileThatCouldNotBePurgedKeepsItsAliases(): void
    {
        $this->trash->method('getExpired')->willReturn([$this->expiredEntry()]);
        $this->media->method('isExist')->willReturn(true);
        $this->media->method('delete')->willThrowException(new RuntimeException('permission denied'));

        $this->pathAlias->expects($this->never())->method('forget');

        $this->bin->purgeExpired();
    }

    /**
     * @return array<string, int|string>
     */
    private function expiredEntry(): array
    {
        return [
            'entity_id' => 7,
            'original_path' => 'wysiwyg/a.jpg',
            'trash_path' => 'nebula/trash/' . self::BATCH . '/wysiwyg/a.jpg',
            'deleted_at' => 1700000000,
        ];
    }
}
