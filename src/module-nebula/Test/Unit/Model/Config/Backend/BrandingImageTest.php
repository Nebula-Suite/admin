<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\Model\Config\Backend;

use PHPUnit\Framework\TestCase;
use Nebula\Core\Model\Config\Backend\BrandingFavicon;
use Nebula\Core\Model\Config\Backend\BrandingImage;

class BrandingImageTest extends TestCase
{
    public function testALogoAcceptsTheWebFormatsALogoComesIn(): void
    {
        self::assertSame(
            ['jpg', 'jpeg', 'gif', 'png', 'webp', 'svg'],
            $this->allowedExtensionsOf(BrandingImage::class)
        );
    }

    public function testAFaviconAlsoAcceptsIcoAndApng(): void
    {
        $allowed = $this->allowedExtensionsOf(BrandingFavicon::class);

        self::assertContains('ico', $allowed);
        self::assertContains('apng', $allowed);
        self::assertContains('svg', $allowed);
        self::assertContains('png', $allowed);
    }

    public function testBothInheritTheBaseModelThatHonoursUploadDir(): void
    {
        // The whole point of these classes: Backend\Image reads <upload_dir>; Backend\Image\Logo
        // and \Favicon override _getUploadDir() to a fixed core directory and would send uploads
        // where the view models never look.
        self::assertTrue(is_subclass_of(BrandingImage::class, \Magento\Config\Model\Config\Backend\Image::class));
        self::assertFalse(is_subclass_of(BrandingImage::class, \Magento\Config\Model\Config\Backend\Image\Logo::class));
        self::assertFalse(is_subclass_of(BrandingFavicon::class, \Magento\Config\Model\Config\Backend\Image\Favicon::class));
    }

    /**
     * @param class-string $class
     * @return string[]
     */
    private function allowedExtensionsOf(string $class): array
    {
        $instance = $this->getMockBuilder($class)->disableOriginalConstructor()->onlyMethods([])->getMock();
        $method = new \ReflectionMethod($class, '_getAllowedExtensions');

        return $method->invoke($instance);
    }
}
