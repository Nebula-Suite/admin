<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model;

use Magento\Framework\Image\Adapter\Gd2;
use Magento\Framework\Image\Adapter\ImageMagick;
use Magento\Framework\Image\AdapterFactory;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Nebula\Theme\Model\ProductImageFormats;

/**
 * The product gallery's allowlist is DERIVED from the configured image adapter, and the point of
 * these tests is that it stays derived.
 *
 * A product image is re-opened through that adapter for every cache size, in the admin grid, in
 * emails and in exports. Accepting a source the adapter cannot read does not produce a slightly
 * worse image, it produces a product with no image anywhere, found long after the upload. So the
 * dangerous direction is over-reporting, and that is what most of this file pins.
 *
 * The Gd2 case is not hypothetical caution: Magento's `Gd2::$_callbacks` covers GIF/JPEG/PNG/XBM/
 * WBMP only, is `private static`, and `_getCallback()` is private — so the map cannot be widened by
 * subclassing, and an install on Gd2 can never grow WebP support however much we would like it to.
 */
final class ProductImageFormatsTest extends TestCase
{
    private function formats(?object $adapter): ProductImageFormats
    {
        $factory = $this->createMock(AdapterFactory::class);

        if ($adapter === null) {
            $factory->method('create')->willThrowException(new \RuntimeException('no adapter'));
        } else {
            $factory->method('create')->willReturn($adapter);
        }

        return new ProductImageFormats($factory);
    }

    public function testGd2GetsMagentosOwnFourAndNothingMore(): void
    {
        $formats = $this->formats($this->createMock(Gd2::class));

        self::assertSame(['jpg', 'jpeg', 'gif', 'png'], $formats->getExtensions());
        self::assertFalse($formats->isModernFormat('webp'));
        self::assertFalse($formats->isModernFormat('avif'));
    }

    /**
     * The failure that matters most: no adapter at all must not widen anything. An exception here
     * used to be the kind of thing that gets caught and defaulted to "allow", which is the wrong
     * direction for a gate.
     */
    public function testAnUnavailableAdapterFallsBackToTheCoreFour(): void
    {
        $formats = $this->formats(null);

        self::assertSame(['jpg', 'jpeg', 'gif', 'png'], $formats->getExtensions());
        self::assertFalse($formats->isModernFormat('webp'));
    }

    public function testAcceptAttributeDeduplicatesTheSharedJpegMime(): void
    {
        // jpg and jpeg share image/jpeg. Four extensions, three MIME types.
        self::assertSame(
            'image/jpeg,image/gif,image/png',
            $this->formats($this->createMock(Gd2::class))->getAcceptAttribute()
        );
    }

    /**
     * ImageMagick is the only adapter that can widen, and even then only to what the linked library
     * was built with. This asserts the shape of the answer rather than a specific format, because
     * WebP and AVIF availability genuinely differ per box — the machine this was written on has
     * WebP and no AVIF, which is exactly why the class asks rather than hardcoding the pair.
     *
     * Whether a PHP build carries the extension differs per runner and per minor, so this and the
     * test below each cover the branch their PHP actually takes.
     */
    #[RequiresPhpExtension('imagick')]
    public function testImageMagickIsAskedRatherThanAssumed(): void
    {
        $formats = $this->formats($this->createMock(ImageMagick::class));
        $supported = \Imagick::queryFormats();

        foreach (['webp', 'avif'] as $extension) {
            self::assertSame(
                in_array(strtoupper($extension), $supported, true),
                $formats->isModernFormat($extension),
                sprintf('%s must be offered if and only if this ImageMagick can decode it.', $extension)
            );
        }

        // Whatever the answer, Magento's four are never lost.
        foreach (['jpg', 'jpeg', 'gif', 'png'] as $core) {
            self::assertContains($core, $formats->getExtensions());
        }
    }

    /**
     * The ImageMagick adapter configured on a PHP without the extension: nothing can be asked, so
     * nothing may widen. PHPUnit has no attribute for an absent extension, hence the explicit skip.
     */
    public function testImageMagickWithoutTheExtensionGetsTheCoreFour(): void
    {
        if (extension_loaded('imagick')) {
            self::markTestSkipped('Imagick is installed here; the test above covers this PHP.');
        }

        $formats = $this->formats($this->createMock(ImageMagick::class));

        self::assertSame(['jpg', 'jpeg', 'gif', 'png'], $formats->getExtensions());
        self::assertFalse($formats->isModernFormat('webp'));
        self::assertFalse($formats->isModernFormat('avif'));
    }
}
