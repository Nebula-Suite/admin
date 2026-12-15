<?php

declare(strict_types=1);

namespace Nebula\Core\Plugin;

use Magento\Framework\View\Page\Config\Renderer;
use Nebula\Core\Api\V1\AdminThemeStateInterface;

/**
 * Stops Magento adding its own icon links to an admin page Nebula is rendering.
 *
 * `Renderer::prepareFavicon()` registers two page assets on every page, `icon` and
 * `shortcut-icon`, both `type="image/x-icon"`. The Nebula admin theme's root.phtml emits its own
 * `rel="icon"` and `rel="apple-touch-icon"` further down the same head. So the rendered admin
 * carries two competing `rel="icon"` tags and the browser picks between them — which means the
 * admin favicon setting applies or does not depending on document order rather than on the
 * setting. A branding control that works on one install and silently does not on another is
 * harder to support than no control at all.
 *
 * WHY REMOVE RATHER THAN ROUTE THROUGH THE PAGE CONFIG. Feeding the Nebula favicon into Magento's
 * own favicon machinery was the tidier-looking option and it does not work. That path hardcodes
 * `type="image/x-icon"` on both tags, while the Nebula favicon is a PNG (`nebula-logo.png` by
 * default, and the setting accepts uploads), so it would advertise a PNG as an x-icon. It also
 * takes its URL from `design/head/shortcut_icon`, which is a per-store STOREFRONT design setting;
 * admin branding would then be a function of a storefront config value.
 *
 * Only `rel="icon"` is duplicated. Magento's other tag is `rel="shortcut icon"` and the theme's
 * is `rel="apple-touch-icon"`, so each of those is unique — but they are dropped together here,
 * because leaving `shortcut icon` behind pointing at a different image is the same defect wearing
 * a legacy attribute name.
 *
 * Registered in adminhtml only, and stands down under a legacy admin theme: there the Nebula
 * root.phtml is not rendering, nothing emits a replacement, and suppressing Magento's would leave
 * the page with no icon at all.
 */
class ReplaceMagentoFavicon
{
    public function __construct(
        private readonly AdminThemeStateInterface $themeState,
    ) {
    }

    /**
     * @param \Magento\Framework\View\Page\Config\Renderer $subject
     * @param callable $proceed
     * @return void
     */
    public function aroundPrepareFavicon(Renderer $subject, callable $proceed)
    {
        if ($this->themeState->isNebulaRendering()) {
            return;
        }

        $proceed();
    }
}
