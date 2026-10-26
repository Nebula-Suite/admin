<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Model;

use Magento\Catalog\Model\ImageUploader;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * An image label's file: what the form posts for it, and where it is served.
 *
 * The column stores the path under media, never a URL, so moving media to another host or a CDN
 * does not leave labels pointing at the old one.
 */
class LabelImage
{
    public function __construct(
        private readonly ImageUploader $uploader,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * The value to store for a posted image field.
     *
     * The image field posts `[0][delete]` when the merchant removed the image, `[0][tmp_name]` with
     * a fresh upload still in the tmp directory, and the stored name and URL otherwise.
     *
     * @param mixed $posted the image post value
     * @param string|null $stored the path currently stored
     * @return string|null
     * @throws LocalizedException when the upload cannot be moved out of the tmp directory
     */
    public function fromPost(mixed $posted, ?string $stored): ?string
    {
        $row = is_array($posted) ? ($posted[0] ?? null) : null;
        if (!is_array($row)) {
            return $stored;
        }

        if (!empty($row['delete'])) {
            return null;
        }

        $file = $this->fileName((string) ($row['file'] ?? ''));
        if (($row['tmp_name'] ?? '') === '' || $file === '') {
            return $stored;
        }

        return (string) $this->uploader->moveFileFromTmp($file, true);
    }

    /**
     * The stored path in the shape the image field reads: one row with a name and a preview URL.
     *
     * @param string|null $path path under media
     * @return array<int, array{name: string, url: string}>
     */
    public function formValue(?string $path): array
    {
        $url = $this->url($path);

        return $url === null ? [] : [['name' => $this->fileName((string) $path), 'url' => $url]];
    }

    /**
     * Public URL of a stored image path.
     *
     * @param string|null $path path under media
     * @return string|null
     */
    public function url(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        return $this->storeManager->getStore()->getBaseUrl(UrlInterface::URL_TYPE_MEDIA) . ltrim($path, '/');
    }

    /**
     * The last path segment, so a posted name cannot reach outside the folder it is joined to.
     *
     * @param string $path
     * @return string
     */
    private function fileName(string $path): string
    {
        $segments = explode('/', str_replace('\\', '/', $path));

        return (string) end($segments);
    }
}
