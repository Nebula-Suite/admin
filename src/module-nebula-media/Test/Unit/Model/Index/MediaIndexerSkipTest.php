<?php

declare(strict_types=1);

namespace Nebula\Media\Test\Unit\Model\Index;

use Magento\Framework\Filesystem;
use PHPUnit\Framework\TestCase;
use Nebula\Media\Model\AllowedMediaFolders;
use Nebula\Media\Model\Index\MediaIndexer;
use Nebula\Media\Model\ResourceModel\AssetIndex;
use ReflectionMethod;

/**
 * What the walk refuses to enter.
 *
 * Tested through reflection, which normally is not worth defending, and here is: the predicate is
 * the entire safety property, driving it through `reindex()` needs a real filesystem walk, and the
 * two cases that matter are both ones that produced NO visible symptom. Every leaked row lands
 * with `is_browsable = 0`, so nothing in the UI ever looks wrong — the index just quietly grows.
 * A test that can only see the listing could not have caught either of these.
 */
class MediaIndexerSkipTest extends TestCase
{
    private ReflectionMethod $isSkipped;

    private MediaIndexer $indexer;

    protected function setUp(): void
    {
        $this->indexer = new MediaIndexer(
            $this->createMock(Filesystem::class),
            $this->createMock(AssetIndex::class),
            $this->createMock(AllowedMediaFolders::class)
        );

        $this->isSkipped = new ReflectionMethod($this->indexer, 'isSkipped');
    }

    /**
     * The self-feeding loop. Free's thumbnail cache writes into `nebula/thumbs` the first time a
     * folder is browsed, so indexing it would list files that browsing had created, and browsing
     * those would create more. The library would grow every time someone looked at it.
     */
    public function testSkipsFreesOwnThumbnailCache(): void
    {
        $this->assertTrue($this->skipped('nebula/thumbs'));
        $this->assertTrue($this->skipped('nebula/thumbs/ab/cd'));
    }

    /**
     * Indexing the trash would put every file a merchant just deleted straight back into the
     * listing they deleted it from — a working trash presenting as a broken delete.
     */
    public function testSkipsTheTrash(): void
    {
        $this->assertTrue($this->skipped('nebula/trash'));
        $this->assertTrue($this->skipped('nebula/trash/20260813120000ab/wysiwyg'));
    }

    public function testSkipsProsDerivativeCache(): void
    {
        $this->assertTrue($this->skipped('nebula/cache'));
        $this->assertTrue($this->skipped('nebula/cache/a4/c2'));
    }

    /**
     * The one that actually leaked. Magento concatenates its `.thumbs` prefix with the
     * storage-root relative path, and when the storage root IS the media root the separator is
     * lost, so the directory on disk is named `.thumbswysiwyg`. Exact-match and prefix-with-slash
     * both miss it; eight of core's thumbnails were indexed as library assets because of it.
     */
    public function testSkipsMagentosMalformedThumbnailDirectory(): void
    {
        $this->assertTrue($this->skipped('.thumbswysiwyg'), 'the spelling that actually exists on disk');
        $this->assertTrue($this->skipped('.thumbswysiwyg/womens'));
        $this->assertTrue($this->skipped('.thumbscatalog/category'));
        $this->assertTrue($this->skipped('.thumbs'), 'and the spelling the docs describe');
        $this->assertTrue($this->skipped('.thumbs/wysiwyg'));
    }

    /**
     * Nested, because a `.thumbs` folder is created beside the images it describes rather than only
     * at the root.
     */
    public function testSkipsAThumbnailDirectoryFoundPartWayDown(): void
    {
        $this->assertTrue($this->skipped('wysiwyg/womens/.thumbs'));
        $this->assertTrue($this->skipped('wysiwyg/womens/.thumbswysiwyg/deep'));
    }

    /**
     * The largest source of junk by far, and invisible for the same reason as the others: none of
     * it is browsable, so the listing looked right while the index carried 2,111 derivative rows
     * across 457 directories on this install alone.
     */
    public function testSkipsMagentosProductImageCacheButNotProductImages(): void
    {
        $this->assertTrue($this->skipped('catalog/product/cache'));
        $this->assertTrue($this->skipped('catalog/product/cache/e6ff421fc4529233adbd59535b511bb6/m/b'));

        // The uploads themselves stay indexed. They are real files a merchant can be referred to,
        // and excluding them would make "where is this image used" unanswerable for products.
        $this->assertFalse($this->skipped('catalog/product'));
        $this->assertFalse($this->skipped('catalog/product/m/b'));
        $this->assertFalse($this->skipped('catalog/category'));
    }

    /**
     * The other half of the claim. A rule broad enough to catch `.thumbswysiwyg` must not start
     * eating real folders, and `wysiwyg` is the one folder this whole subsystem exists to show.
     */
    public function testDoesNotSkipTheLibraryItself(): void
    {
        $this->assertFalse($this->skipped(''));
        $this->assertFalse($this->skipped('wysiwyg'));
        $this->assertFalse($this->skipped('wysiwyg/womens'));
        $this->assertFalse($this->skipped('catalog/category'));
        $this->assertFalse($this->skipped('nebula'), 'the parent is browsable; only the caches are not');
        $this->assertFalse($this->skipped('nebula/uploads'));
    }

    /**
     * A folder whose name merely CONTAINS a skipped name is a different folder.
     */
    public function testDoesNotSkipALookalikeName(): void
    {
        $this->assertFalse($this->skipped('tmpfiles'));
        $this->assertFalse($this->skipped('imports'));
        $this->assertFalse($this->skipped('my-nebula/cache-notes'));
    }

    public function testIgnoresSurroundingSlashes(): void
    {
        $this->assertTrue($this->skipped('/nebula/thumbs/'));
        $this->assertFalse($this->skipped('/wysiwyg/'));
    }

    private function skipped(string $directory): bool
    {
        return (bool) $this->isSkipped->invoke($this->indexer, $directory);
    }
}
