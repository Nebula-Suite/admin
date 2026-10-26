<?php

declare(strict_types=1);

namespace Nebula\Core\Model\Config\Backend;

/**
 * The favicon variant of {@see BrandingImage}: same upload-dir contract, plus the formats a
 * browser tab accepts that a logo does not need (ICO, APNG). Core's Backend\Image\Favicon has
 * the same `media/favicon/` blind spot as Logo, which is why it is not used here.
 */
class BrandingFavicon extends BrandingImage
{
    /**
     * @return string[]
     */
    protected function _getAllowedExtensions()
    {
        return ['ico', 'png', 'gif', 'jpg', 'jpeg', 'apng', 'svg', 'webp'];
    }
}
