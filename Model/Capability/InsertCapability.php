<?php

declare(strict_types=1);

namespace Nebula\Media\Model\Capability;

use Magento\Cms\Model\Wysiwyg\Images\Storage;
use Nebula\Media\Api\V1\MediaCapabilityInterface;

/**
 * Free's own capability: inserting a chosen image into an editor.
 *
 * This is the picker half of the media surface. The alt text, alignment and size fields exist to
 * describe one *usage* of an image and are returned to whatever opened the picker; they are not
 * library behaviour, which is why they live in a capability rather than in the browser itself.
 *
 * It also carries the upload `accept` list, and that is the more interesting half. The template
 * used to hardcode `image/jpeg,image/png,image/gif,image/webp,image/avif,image/svg+xml`, which
 * on a free install advertised three formats the backend then refused: WebP and AVIF only work
 * once Nebula Pro's plugin widens `Storage`'s extension list, and SVG is refused in both tiers
 * by policy. Reading the effective list means the file dialog offers what this install actually
 * accepts, and it changes on its own when Pro is installed or removed.
 *
 * Free registering a real capability is deliberate. See {@see \Nebula\Media\Model\MediaCapabilityPool}.
 */
class InsertCapability implements MediaCapabilityInterface
{
    /**
     * Extension to MIME, for the file dialog's `accept` attribute.
     *
     * A map rather than `image/*` because `image/*` in a file dialog also offers HEIC, TIFF, BMP
     * and SVG, all of which the upload path then rejects, and rather than `.jpg,.png` because a
     * camera roll on a phone filters by MIME. Extensions with no entry here are dropped from
     * `accept` rather than guessed at: `accept` is a hint, and a wrong hint is worse than a
     * narrow one because the upload still fails, just later and with a worse message.
     */
    private const MIME_BY_EXTENSION = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'avif' => 'image/avif',
    ];

    /** The alignments the picker offers, in the order it renders them. */
    private const ALIGNMENTS = ['none', 'left', 'center', 'right'];

    public function __construct(
        private readonly Storage $storage
    ) {
    }

    public function getCode(): string
    {
        return 'insert';
    }

    /**
     * Always. Anyone who can open the media surface can insert from it; there is no separate
     * permission for choosing an image you are already allowed to see.
     */
    public function isAvailable(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function getConfig(): array
    {
        return [
            'accept' => $this->acceptAttribute(),
            'alignments' => self::ALIGNMENTS,
        ];
    }

    /**
     * The `accept` attribute value for this install's upload input.
     */
    private function acceptAttribute(): string
    {
        $mimes = [];

        foreach ($this->allowedExtensions() as $extension) {
            $mime = self::MIME_BY_EXTENSION[$extension] ?? null;

            if ($mime !== null && !in_array($mime, $mimes, true)) {
                $mimes[] = $mime;
            }
        }

        // An install that somehow allows nothing recognisable gets the three formats every tier
        // accepts, rather than an empty `accept` that silently offers every file on the disk.
        return $mimes === []
            ? 'image/jpeg,image/png,image/gif'
            : implode(',', $mimes);
    }

    /**
     * @return string[]
     */
    private function allowedExtensions(): array
    {
        $extensions = $this->storage->getAllowedExtensions('image');

        if (!is_array($extensions)) {
            return [];
        }

        return array_map(
            static fn ($extension): string => strtolower(trim((string) $extension)),
            $extensions
        );
    }
}
