<?php

declare(strict_types=1);

namespace Nebula\Media\Test\Unit\Plugin;

use Magento\Cms\Model\Wysiwyg\Images\Storage;
use Nebula\Media\Plugin\SkipThumbnailForFiles;
use PHPUnit\Framework\TestCase;

class SkipThumbnailForFilesTest extends TestCase
{
    public function testAPdfIsNotOpenedAsAnImage(): void
    {
        $called = false;
        $proceed = static function () use (&$called) {
            $called = true;

            return 'thumb';
        };

        $result = (new SkipThumbnailForFiles())->aroundResizeFile(
            $this->createMock(Storage::class),
            $proceed,
            '/media/wysiwyg/Brochure.PDF'
        );

        $this->assertFalse($result);
        $this->assertFalse($called);
    }

    public function testAnImageStillGetsItsThumbnail(): void
    {
        $result = (new SkipThumbnailForFiles())->aroundResizeFile(
            $this->createMock(Storage::class),
            static fn (string $source, bool $keepRatio) => 'thumb',
            '/media/wysiwyg/hero.jpg'
        );

        $this->assertSame('thumb', $result);
    }
}
