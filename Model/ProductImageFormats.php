<?php

declare(strict_types=1);

namespace Nebula\Theme\Model;

use Magento\Framework\Image\Adapter\AdapterInterface;
use Magento\Framework\Image\Adapter\ImageMagick;
use Magento\Framework\Image\AdapterFactory;

/**
 * Which image formats the product gallery may accept on THIS install.
 *
 * The question is not "what would we like to support" but "what can the configured image adapter
 * actually decode", and those are different answers on different boxes. A product image is not a
 * file we merely store: Magento re-opens it through the same adapter for every cache size, in the
 * admin grid, in emails and in exports. A source the adapter cannot read is not a slightly degraded
 * product image, it is a product with no image anywhere, discovered later and far from the upload.
 *
 * So the allowlist is derived, never declared:
 *
 *   Gd2          jpg, jpeg, gif, png. Magento's own callback map (Gd2::$_callbacks) has entries for
 *                GIF/JPEG/PNG/XBM/WBMP and nothing else. It is `private static` and `_getCallback()`
 *                is private, so the map cannot be extended by a subclass — measured 2026-08-21, and
 *                the reason this class reports capability rather than trying to add it.
 *   ImageMagick  the core four plus whatever `Imagick::queryFormats()` reports. On the box this was
 *                written on that means WebP but NOT AVIF, which is exactly why AVIF is not simply
 *                hardcoded alongside WebP: the two are not available together.
 *   anything else  the core four. An adapter we do not recognise gets the conservative answer.
 *
 * Both the upload controller's allowlist and the file dialog's `accept` hint read this, so the two
 * cannot drift apart. That mirrors {@see \Nebula\Media\Model\Capability\InsertCapability},
 * which made the same argument for the media library: a dialog that offers a format the backend
 * then refuses is worse than a narrow one, because the upload still fails, just later and with a
 * worse message.
 */
class ProductImageFormats
{
    /** Magento's own product-gallery list, and the floor for every adapter. */
    private const CORE = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'png' => 'image/png',
    ];

    /** Candidates, offered only when the adapter proves it can decode them. */
    private const MODERN = [
        'webp' => 'image/webp',
        'avif' => 'image/avif',
    ];

    /** @var array<string, string>|null */
    private ?array $resolved = null;

    public function __construct(
        private readonly AdapterFactory $adapterFactory
    ) {
    }

    /**
     * Extension => MIME, for this install.
     *
     * @return array<string, string>
     */
    public function getMimeTypes(): array
    {
        if ($this->resolved !== null) {
            return $this->resolved;
        }

        $formats = self::CORE;

        try {
            $adapter = $this->adapterFactory->create();
        } catch (\Throwable) {
            // No adapter, no widening. The core four are what Magento shipped, so this is the
            // behaviour that was there before us.
            return $this->resolved = $formats;
        }

        foreach (self::MODERN as $extension => $mime) {
            if ($this->canDecode($adapter, $extension)) {
                $formats[$extension] = $mime;
            }
        }

        return $this->resolved = $formats;
    }

    /**
     * @return string[]
     */
    public function getExtensions(): array
    {
        return array_keys($this->getMimeTypes());
    }

    /**
     * The `accept` attribute for a product-gallery file input. De-duplicated, because jpg and jpeg
     * share a MIME and a dialog listing `image/jpeg` twice is merely untidy in the markup but reads
     * as a bug in a review.
     */
    public function getAcceptAttribute(): string
    {
        return implode(',', array_values(array_unique($this->getMimeTypes())));
    }

    /**
     * True when the format is one this install added on top of Magento's four. The upload plugin
     * uses it to decide whether it has anything to do at all.
     */
    public function isModernFormat(string $extension): bool
    {
        $extension = strtolower($extension);

        return isset(self::MODERN[$extension]) && isset($this->getMimeTypes()[$extension]);
    }

    private function canDecode(AdapterInterface $adapter, string $extension): bool
    {
        // Only ImageMagick is known to read anything beyond Magento's Gd2 map, and even then only
        // what the linked ImageMagick was built with. Asking the library beats assuming.
        if (!$adapter instanceof ImageMagick || !class_exists(\Imagick::class)) {
            return false;
        }

        try {
            return in_array(strtoupper($extension), \Imagick::queryFormats(), true);
        } catch (\Throwable) {
            return false;
        }
    }
}
