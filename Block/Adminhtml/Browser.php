<?php

declare(strict_types=1);

namespace Nebula\Media\Block\Adminhtml;

use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Nebula\Media\Model\MediaCapabilityPool;
use Throwable;

/**
 * The media browser itself, as a block, so contributions have somewhere to land.
 *
 * `media/browser.phtml` used to be pulled into its two hosts with a raw
 * `include $block->getTemplateFile(...)`, which meant `$block` inside it was whichever host was
 * rendering and there was no block tree inside the browser at all. Nothing could be added to it
 * from layout XML, by anyone, which is why the first proposal's "declare four named containers"
 * plan could not have worked as written.
 *
 * This block carries no config of its own. Both hosts already build the `x-data` payload; this
 * exists purely so `browser.phtml` has a real `$block`, and so the four aliases below have a
 * parent to be children of:
 *
 *   toolbar_extra     extra toolbar controls
 *   tile_overlay      per-tile badges and quick actions
 *   detail_panels     detail sidebar sections
 *   preview_overlay   a positioned slot layered over the detail preview image
 *
 * TWO INSTANCES, AND WHY IT MATTERS. The browser renders twice in a Nebula admin: once as the
 * page (`nebula.media.browser`, from `nebulamedia_gallery_index.xml`) and once as the picker
 * modal that `default.xml` puts on every admin screen (`nebula.media.browser.modal`). Both are
 * present on the media page itself. Contributions fill `nebula.media.browser` only, so the
 * always-present modal stays a plain picker; wanting a capability in the modal too means adding
 * a second, deliberate `referenceBlock` for it.
 */
class Browser extends Template
{
    /** What every tier accepts, when the capability cannot be read for any reason. */
    private const FALLBACK_ACCEPT = 'image/jpeg,image/png,image/gif';

    public function __construct(
        Context $context,
        private readonly MediaCapabilityPool $capabilityPool,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * The `accept` attribute for the upload input.
     *
     * Server rendered rather than bound from the `x-data` config, so the file dialog is correct
     * on the first click rather than after Alpine boots, and so it still works if the component
     * fails to mount at all.
     *
     * The template used to hardcode six MIME types, three of which the free backend refuses.
     * This asks the `insert` capability, which reads the extension list this install actually
     * has, so installing or removing Nebula Pro changes the dialog with no template edit.
     */
    public function getUploadAccept(): string
    {
        try {
            $accept = $this->capabilityPool->getMergedConfig()['insert']['accept'] ?? null;
        } catch (Throwable) {
            // The pool logs its own reason via the config plugin. Rendering an upload control
            // that offers slightly too much beats rendering no page.
            return self::FALLBACK_ACCEPT;
        }

        return is_string($accept) && $accept !== '' ? $accept : self::FALLBACK_ACCEPT;
    }
}
