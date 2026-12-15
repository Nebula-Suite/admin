<?php

declare(strict_types=1);

namespace Nebula\Media\Test\Unit\Model;

use Magento\Framework\Filesystem;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\Media\Model\DuplicateFinder;
use Nebula\Media\Model\DuplicateVerdict;
use Nebula\Media\Model\ResourceModel\AssetIndex;
use RuntimeException;

/**
 * The third state is the whole test.
 *
 * `content_hash` is written on the upload path only — the CLI walk does not read 50,000 files to
 * fill it — so most rows are NULL and a miss means either "no duplicate" or "nothing here has ever
 * been hashed". Collapsing those into a boolean answers the reassuring one, and a merchant told
 * "no duplicates" about an unhashed folder has been handed a fact that was never checked.
 */
class DuplicateFinderTest extends TestCase
{
    private const HASH = 'da39a3ee5e6b4b0d3255bfef95601890afd80709';
    private const UPLOADED = 'wysiwyg/new.png';

    /**
     * @param array<int, array<string, mixed>> $matches
     * @param array{total: int, hashed: int} $coverage
     */
    private function finder(array $matches, array $coverage): DuplicateFinder
    {
        $index = $this->createMock(AssetIndex::class);
        $index->method('findByContentHash')->willReturn($matches);
        $index->method('hashCoverage')->willReturn($coverage);

        return new DuplicateFinder(
            $this->createMock(Filesystem::class),
            $index,
            $this->createMock(LoggerInterface::class)
        );
    }

    public function testAMatchIsReportedAsADuplicate(): void
    {
        $verdict = $this->finder(
            [['path' => 'wysiwyg/old.png', 'basename' => 'old.png']],
            ['total' => 10, 'hashed' => 10]
        )->find(self::HASH, 'wysiwyg', self::UPLOADED);

        $this->assertTrue($verdict->isDuplicate());
        $this->assertSame(DuplicateVerdict::STATE_DUPLICATE, $verdict->state);
        $this->assertSame('wysiwyg/old.png', $verdict->matches[0]['path']);
    }

    /**
     * A miss in a FULLY hashed folder is a real answer.
     */
    public function testNoMatchInAFullyHashedFolderIsAnAnswer(): void
    {
        $verdict = $this->finder([], ['total' => 10, 'hashed' => 10])
            ->find(self::HASH, 'wysiwyg', self::UPLOADED);

        $this->assertFalse($verdict->isDuplicate());
        $this->assertSame(DuplicateVerdict::STATE_NONE, $verdict->state);
    }

    /**
     * The same miss in a PARTLY hashed folder is not. This is the case that exists in the wild:
     * every folder the CLI walk filled reads this way until something uploads into it.
     */
    public function testNoMatchInAPartlyHashedFolderIsNotAnAnswer(): void
    {
        $verdict = $this->finder([], ['total' => 50, 'hashed' => 3])
            ->find(self::HASH, 'wysiwyg', self::UPLOADED);

        $this->assertFalse($verdict->isDuplicate());
        $this->assertSame(DuplicateVerdict::STATE_UNKNOWN, $verdict->state);
        $this->assertSame(47, $verdict->unhashedCount, 'the merchant is told how much was not checked');
    }

    public function testAnUnhashableFileIsUnknownRatherThanClean(): void
    {
        $verdict = $this->finder([], ['total' => 10, 'hashed' => 10])
            ->find('', 'wysiwyg', self::UPLOADED);

        $this->assertSame(DuplicateVerdict::STATE_UNKNOWN, $verdict->state);
    }

    /**
     * A lookup that throws must not read as "clean". Same rule as the usage pool: a failed check
     * is not a passed one.
     */
    public function testAFailedLookupIsUnknownRatherThanClean(): void
    {
        $index = $this->createMock(AssetIndex::class);
        $index->method('findByContentHash')->willThrowException(new RuntimeException('table gone'));

        $finder = new DuplicateFinder(
            $this->createMock(Filesystem::class),
            $index,
            $this->createMock(LoggerInterface::class)
        );

        $this->assertSame(
            DuplicateVerdict::STATE_UNKNOWN,
            $finder->find(self::HASH, 'wysiwyg', self::UPLOADED)->state
        );
    }

    /**
     * An empty folder cannot hide a duplicate, so a miss there is an answer rather than doubt.
     * Without this, the first upload into any new folder would report "cannot check".
     */
    public function testAnEmptyFolderIsCleanNotUnknown(): void
    {
        $verdict = $this->finder([], ['total' => 0, 'hashed' => 0])
            ->find(self::HASH, 'wysiwyg/new-folder', self::UPLOADED);

        $this->assertSame(DuplicateVerdict::STATE_NONE, $verdict->state);
    }
}
