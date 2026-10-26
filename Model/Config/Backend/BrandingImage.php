<?php

declare(strict_types=1);

namespace Nebula\Core\Model\Config\Backend;

use Magento\Config\Model\Config\Backend\Image;

/**
 * Backend model for Nebula's branding uploads (login logo, sidebar logo).
 *
 * Why not core's Backend\Image\Logo: that class ignores the field's `<upload_dir>` and writes
 * every upload to `media/logo/`, while LoginBranding and AdminBranding build their URLs from
 * `media/nebula/login/` and `media/nebula/admin/`. The upload succeeded, the config value was
 * stored, and the first screen anyone saw showed a broken image. The base Backend\Image honours
 * `<upload_dir>` (with `scope_info`, so a store-scoped upload lands under `stores/<id>/` and the
 * stored value carries that prefix — exactly what the view models prepend their directory to).
 *
 * The extension list is the base one plus WebP and SVG: SVG is what a logo usually is, and core
 * allows it for the storefront logo; both are only ever rendered through <img>, which does not
 * execute script. Test\Unit\Etc\BrandingUploadDirsMatchTheViewModelsTest pins that every image
 * field in system.xml uses this model with an upload_dir the view models agree with.
 */
class BrandingImage extends Image
{
    /**
     * @return string[]
     */
    protected function _getAllowedExtensions()
    {
        return ['jpg', 'jpeg', 'gif', 'png', 'webp', 'svg'];
    }
}
