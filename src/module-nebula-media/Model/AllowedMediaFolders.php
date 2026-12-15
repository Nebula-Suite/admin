<?php

declare(strict_types=1);

namespace Nebula\Media\Model;

use Magento\Cms\Helper\Wysiwyg\Images;
use Magento\Framework\App\Config\ScopeConfigInterface;

/**
 * Is a media folder one the media browser is allowed to touch?
 *
 * Magento answers this in `Storage::isDirectoryAllowed()`, which is **private**, so every
 * operation routed through `Storage` (list, upload, create, delete) inherits the check and
 * anything that talks to the driver directly does not. That asymmetry was a real hole:
 * `MediaPicker::renameFile()` and `renameDirectory()` called `DriverInterface::rename()`
 * themselves, so a `Magento_Cms::media_gallery` holder could rename `catalog/product` or
 * `downloadable/files` wholesale. Path confinement was never the problem — the storage root
 * is `pub/media`, not `pub/media/wysiwyg`, so staying inside it proves nothing.
 *
 * This reads the same config node core reads and rebuilds the same pattern, so a third party
 * that appends a folder (as `Magento_Catalog` does for `catalog/category`) widens core and
 * Nebula together, and the two can never disagree about a given path.
 *
 * `\b(?!-)` in the pattern is core's, and it is load bearing: without it `wysiwyg-backup`
 * matches a `wysiwyg` allowance. It is kept verbatim rather than reinvented.
 */
class AllowedMediaFolders
{
    /** @var string Same node `Storage` reads. Contributed to by Magento_Cms and Magento_Catalog. */
    private const CONFIG_PATH = 'system/media_storage_configuration/allowed_resources/media_gallery_image_folders';

    /**
     * Folders no configuration may open up, whatever it says.
     *
     * Core's allow list is opt-in, so on a default install this list is redundant. It stops
     * mattering only for as long as nobody writes `<media_gallery_image_folders>` with a broad
     * value; a merchant or a third party adding one should not be able to hand the media
     * browser customer invoices or purchased downloadables by accident.
     *
     * @var string[]
     */
    private const DENIED_ROOTS = [
        'downloadable',
        'customer',
        'customer_address',
        'import',
        'export',
        'tmp',
        'captcha',
        'analytics',
        'sitemap',
        'theme_customization',
        '.thumbs',
    ];

    /** @var string|null Built once per request; the config cannot change mid-request. */
    private ?string $pattern = null;

    public function __construct(
        private readonly Images $imagesHelper,
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * Is this absolute path inside a folder the browser may read or write?
     *
     * Takes an absolute path rather than a relative one because every caller already holds
     * one, and converting in the caller is where an off-by-one slash turns into a bypass.
     *
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function isAllowedAbsolute(string $absoluteDirectory): bool
    {
        $root = rtrim(str_replace('\\', '/', $this->imagesHelper->getStorageRoot()), '/');
        $normalized = rtrim(str_replace('\\', '/', $absoluteDirectory), '/');

        if ($normalized === $root) {
            // The root itself is never writable, which is also core's answer: the empty
            // sub-path returns false there. `assertNotRoot()` says the same thing louder.
            return false;
        }

        if (strpos($normalized . '/', $root . '/') !== 0) {
            return false;
        }

        return $this->isAllowed(ltrim(substr($normalized, strlen($root)), '/'));
    }

    /**
     * Is this media-root-relative directory allowed? No leading slash.
     */
    public function isAllowed(string $relativeDirectory): bool
    {
        $relativeDirectory = trim(str_replace('\\', '/', $relativeDirectory), '/');

        if ($relativeDirectory === '') {
            return false;
        }

        $firstSegment = strtok($relativeDirectory, '/');
        if ($firstSegment !== false && in_array($firstSegment, self::DENIED_ROOTS, true)) {
            return false;
        }

        return preg_match($this->getPattern(), $relativeDirectory) === 1;
    }

    /**
     * Whether a directory may be LISTED, which is a weaker question than whether it may be written.
     *
     * Writing needs {@see isAllowed()}: a merchant may only upload, rename or delete inside a
     * configured folder. Listing has to be weaker, because the tree has to render the path down to
     * those folders — with `catalog/category` allowed, the root and `catalog` must both open or
     * there is no way to reach it. Neither yields files: every asset outside an allowed folder is
     * indexed with `is_browsable = 0`, so an ancestor lists its subfolders and nothing else.
     *
     * What this refuses is the thing that matters: `downloadable/files`, `customer`, `import` and
     * anything else that is neither an allowed folder nor on the way to one.
     */
    public function isListable(string $relativeDirectory): bool
    {
        $relativeDirectory = trim(str_replace('\\', '/', $relativeDirectory), '/');

        if ($relativeDirectory === '') {
            return true;
        }

        $firstSegment = strtok($relativeDirectory, '/');
        if ($firstSegment !== false && in_array($firstSegment, self::DENIED_ROOTS, true)) {
            return false;
        }

        if ($this->isAllowed($relativeDirectory)) {
            return true;
        }

        foreach ($this->getAllowedRoots() as $root) {
            if (str_starts_with($root . '/', $relativeDirectory . '/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * The configured allowed roots, e.g. `['wysiwyg', 'catalog/category']`.
     *
     * @return string[]
     */
    public function getAllowedRoots(): array
    {
        $folders = $this->scopeConfig->getValue(self::CONFIG_PATH, 'default');

        if (!is_array($folders)) {
            return [];
        }

        $roots = [];
        foreach ($folders as $folder) {
            $folder = trim((string) $folder, '/');
            if ($folder !== '') {
                $roots[] = $folder;
            }
        }

        return $roots;
    }

    /**
     * Rebuild core's allowed-path pattern from the same config values.
     *
     * @see \Magento\Cms\Model\Wysiwyg\Images\Storage::getAllowedPathPattern()
     */
    private function getPattern(): string
    {
        if ($this->pattern !== null) {
            return $this->pattern;
        }

        $alternatives = [];
        foreach ($this->getAllowedRoots() as $folder) {
            $alternatives[] = str_replace('/', '[\/]+', $folder) . '\b(?!-)(?:\/?[a-zA-Z0-9\-\_]+)*\/?$';
        }

        // No configured folders means nothing is allowed, not everything. An empty
        // alternation would compile to `/^()/`, which matches every string.
        $this->pattern = $alternatives === [] ? '/^(?!)/' : '/^(' . implode('|', $alternatives) . ')/';

        return $this->pattern;
    }
}
