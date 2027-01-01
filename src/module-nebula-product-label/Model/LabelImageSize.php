<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Model;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * The size an image label shows at, for the width and height of its `<img>`.
 *
 * The same reading as the storefront core's MediaImageSize, which this module may not depend on.
 */
class LabelImageSize
{
    /** The default of --product-label-image-size in module.css, in pixels. */
    private const MAX_HEIGHT = 40;

    /** @var array<string, array{width: int, height: int, tall: bool}|null> */
    private array $sizes = [];

    public function __construct(
        private readonly Filesystem $filesystem,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * Size of the media file at a URL, scaled down to the label height; `tall` says it was higher.
     *
     * @param string $url
     * @return array{width: int, height: int, tall: bool}|null null for an external or unreadable file
     */
    public function of(string $url): ?array
    {
        if (!array_key_exists($url, $this->sizes)) {
            $this->sizes[$url] = $this->scaled($this->read($url));
        }

        return $this->sizes[$url];
    }

    /**
     * @param array{float, float}|null $size
     * @return array{width: int, height: int, tall: bool}|null
     */
    private function scaled(?array $size): ?array
    {
        if ($size === null || $size[0] <= 0 || $size[1] <= 0) {
            return null;
        }
        [$width, $height] = $size;
        $scale = min(1, self::MAX_HEIGHT / $height);

        return [
            'width' => max(1, (int) round($width * $scale)),
            'height' => max(1, (int) round($height * $scale)),
            'tall' => $height > self::MAX_HEIGHT,
        ];
    }

    /**
     * @param string $url
     * @return array{float, float}|null
     */
    private function read(string $url): ?array
    {
        try {
            $file = $this->mediaFile($url);
            if ($file === '' || str_contains($file, '..')) {
                return null;
            }
            $media = $this->filesystem->getDirectoryRead(DirectoryList::MEDIA);
            if (!$media->isFile($file)) {
                return null;
            }
            if (str_ends_with(strtolower($file), '.svg')) {
                return $this->svg($media->readFile($file));
            }
            $source = $media->readFile($file);
            // PHP raises a notice on an empty string.
            $size = $source === '' ? false : getimagesizefromstring($source);
        } catch (\Throwable) {
            return null;
        }

        return $size ? [(float) $size[0], (float) $size[1]] : null;
    }

    /**
     * Path in the media folder of a URL under the store's media base URL, or '' for any other URL.
     *
     * @param string $url
     * @return string
     */
    private function mediaFile(string $url): string
    {
        $base = $this->storeManager->getStore()->getBaseUrl(UrlInterface::URL_TYPE_MEDIA);

        return str_starts_with($url, $base) ? rawurldecode(substr($url, strlen($base))) : '';
    }

    /**
     * The root element's own width and height, else those of its viewBox.
     *
     * @param string $source
     * @return array{float, float}|null
     */
    private function svg(string $source): ?array
    {
        if (!preg_match('/<svg\b[^>]*>/i', $source, $tag)) {
            return null;
        }
        $hasSize = preg_match('/\swidth=["\']([\d.]+)(?:px)?["\']/', $tag[0], $width)
            && preg_match('/\sheight=["\']([\d.]+)(?:px)?["\']/', $tag[0], $height);
        if ($hasSize) {
            return [(float) $width[1], (float) $height[1]];
        }

        return preg_match('/\sviewBox=["\']\s*\S+[\s,]+\S+[\s,]+([\d.]+)[\s,]+([\d.]+)/', $tag[0], $box)
            ? [(float) $box[1], (float) $box[2]]
            : null;
    }
}
