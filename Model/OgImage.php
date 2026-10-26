<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Model;

use Magento\Catalog\Model\ImageUploader;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Phrase;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * The share image a merchant uploads for a page: what the form posts for it, and where it is served.
 *
 * The column stores the path under media, never a URL, so a shop moving to another media host or
 * CDN does not leave every page pointing at the old one.
 */
class OgImage
{
    private const FOLDER = 'nebula/landing_page';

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
     * @param mixed $posted the og_image post value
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
     * The value to store for an og_image sent over the API: the path under media a read returns.
     *
     * Empty clears the image and the stored path keeps it. Anything else must be a file in the
     * share image folder, which an upload through the admin put there; the API does not upload.
     *
     * @param mixed $sent the og_image value of the request body
     * @param string|null $stored the path currently stored
     * @return string|null
     * @throws InputException when the path is not an image in the share image folder
     */
    public function fromApi(mixed $sent, ?string $stored): ?string
    {
        $path = trim((string) $sent);
        if ($path === '') {
            return null;
        }
        if ($path === $stored) {
            return $stored;
        }

        $folder = preg_quote(self::FOLDER, '#');
        if (!preg_match('#^' . $folder . '/[\w][\w.-]*\.(jpe?g|png|gif)$#i', $path)) {
            throw new InputException(
                new Phrase('"%1" must be an image in %2, such as %2/share.jpg.', ['og_image', self::FOLDER])
            );
        }

        return $path;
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
     */
    private function fileName(string $path): string
    {
        $segments = explode('/', str_replace('\\', '/', $path));

        return (string) end($segments);
    }
}
