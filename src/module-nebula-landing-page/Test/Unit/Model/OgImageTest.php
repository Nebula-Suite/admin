<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Test\Unit\Model;

use Magento\Catalog\Model\ImageUploader;
use Magento\Framework\Exception\InputException;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\LandingPage\Model\OgImage;

class OgImageTest extends TestCase
{
    private function ogImage(?ImageUploader $uploader = null): OgImage
    {
        $store = $this->createStub(Store::class);
        $store->method('getBaseUrl')->willReturn('https://shop.test/media/');
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        return new OgImage($uploader ?? $this->createStub(ImageUploader::class), $storeManager);
    }

    public function testAbsentOrStoredValueKeepsThePath(): void
    {
        $og = $this->ogImage();

        self::assertSame('nebula/landing_page/a.jpg', $og->fromPost(null, 'nebula/landing_page/a.jpg'));
        self::assertSame(
            'nebula/landing_page/a.jpg',
            $og->fromPost([['name' => 'a.jpg', 'url' => 'https://shop.test/media/nebula/landing_page/a.jpg']], 'nebula/landing_page/a.jpg')
        );
    }

    public function testDeleteClearsThePath(): void
    {
        self::assertNull($this->ogImage()->fromPost([['delete' => '1']], 'nebula/landing_page/a.jpg'));
    }

    /**
     * Only the file's base name reaches the uploader, so a crafted post cannot move a file from
     * outside the tmp directory.
     */
    public function testUploadIsMovedOutOfTmpByBaseName(): void
    {
        $uploader = $this->createMock(ImageUploader::class);
        $uploader->expects(self::once())->method('moveFileFromTmp')
            ->with('b.jpg', true)
            ->willReturn('nebula/landing_page/b.jpg');

        self::assertSame(
            'nebula/landing_page/b.jpg',
            $this->ogImage($uploader)->fromPost([['file' => '../../b.jpg', 'tmp_name' => '/tmp/php1']], null)
        );
    }

    public function testFormValueAndUrl(): void
    {
        $og = $this->ogImage();

        self::assertSame([], $og->formValue(null));
        self::assertSame(
            [['name' => 'a.jpg', 'url' => 'https://shop.test/media/nebula/landing_page/a.jpg']],
            $og->formValue('nebula/landing_page/a.jpg')
        );
    }

    public function testAnApiValueKeepsClearsOrReplacesThePath(): void
    {
        $og = $this->ogImage();
        $stored = 'nebula/landing_page/a.jpg';

        self::assertSame($stored, $og->fromApi($stored, $stored));
        self::assertNull($og->fromApi('', $stored));
        self::assertNull($og->fromApi(null, $stored));
        self::assertSame('nebula/landing_page/b.png', $og->fromApi(' nebula/landing_page/b.png ', $stored));
    }

    #[DataProvider('badApiPaths')]
    public function testAnApiPathOutsideTheShareFolderIsRefused(string $path): void
    {
        $this->expectException(InputException::class);

        $this->ogImage()->fromApi($path, null);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function badApiPaths(): array
    {
        return [
            'traversal' => ['nebula/landing_page/../../app/etc/env.php'],
            'other folder' => ['catalog/product/a.jpg'],
            'absolute' => ['/nebula/landing_page/a.jpg'],
            'url' => ['https://evil.test/a.jpg'],
            'not an image' => ['nebula/landing_page/a.php'],
        ];
    }
}
