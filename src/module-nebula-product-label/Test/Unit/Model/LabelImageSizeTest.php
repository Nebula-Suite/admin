<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Test\Unit\Model;

use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\ReadInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\ProductLabel\Model\LabelImageSize;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class LabelImageSizeTest extends TestCase
{
    private const BASE = 'https://shop.test/media/';

    /**
     * @return array<string, array{string, string, array<string, mixed>|null}>
     */
    public static function files(): array
    {
        // A 1x1 GIF: the header is all getimagesizefromstring reads.
        $gif = (string) base64_decode('R0lGODlhAQABAAAAACwAAAAAAQABAAACAkQBADs=');
        $low = ['width' => 60, 'height' => 20, 'tall' => false];
        $tall = ['width' => 80, 'height' => 40, 'tall' => true];

        return [
            'raster' => ['a.gif', $gif, ['width' => 1, 'height' => 1, 'tall' => false]],
            'svg with a size' => ['a.svg', '<svg width="60" height="20px">', $low],
            'svg with only a viewBox' => ['a.svg', '<svg viewBox="0 0 300 150">', $tall],
            'svg with a percentage size' => ['a.svg', '<svg width="100%" height="100%" viewBox="0,0,300,150">', $tall],
            'low svg is not enlarged' => ['a.svg', '<svg viewBox="0 0 60 20">', $low],
            'empty file' => ['a.png', '', null],
            'svg without any size' => ['a.svg', '<svg>', null],
        ];
    }

    /**
     * @param array<string, mixed>|null $expected
     */
    #[DataProvider('files')]
    public function testTheSizeIsTheOneTheLabelShowsAt(string $file, string $source, ?array $expected): void
    {
        self::assertSame($expected, $this->reader([$file => $source])->of(self::BASE . $file));
    }

    public function testAnEncodedNameIsReadFromItsFile(): void
    {
        $size = $this->reader(['a b.svg' => '<svg viewBox="0 0 60 20">'])->of(self::BASE . 'a%20b.svg');

        self::assertSame(60, $size['width'] ?? null);
    }

    public function testAMissingOrForeignFileHasNoSize(): void
    {
        $size = $this->reader(['a.svg' => '<svg viewBox="0 0 60 20">']);

        self::assertNull($size->of(self::BASE . 'gone.svg'));
        self::assertNull($size->of('https://other.test/media/a.svg'));
        self::assertNull($size->of(self::BASE . '../a.svg'));
    }

    /**
     * @param array<string, string> $files
     * @return LabelImageSize
     */
    private function reader(array $files): LabelImageSize
    {
        $media = $this->createStub(ReadInterface::class);
        $media->method('isFile')->willReturnCallback(static fn (string $path): bool => isset($files[$path]));
        $media->method('readFile')->willReturnCallback(static fn (string $path): string => $files[$path]);
        $filesystem = $this->createStub(Filesystem::class);
        $filesystem->method('getDirectoryRead')->willReturn($media);

        $store = $this->createStub(Store::class);
        $store->method('getBaseUrl')->willReturn(self::BASE);
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($store);

        return new LabelImageSize($filesystem, $stores);
    }
}
