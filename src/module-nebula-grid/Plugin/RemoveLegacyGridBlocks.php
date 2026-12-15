<?php

declare(strict_types=1);

namespace Nebula\Grid\Plugin;

use Magento\Backend\Block\Widget\Grid\Container;
use Nebula\Grid\Block\Grid;

/**
 * Blanks a legacy grid container once a Nebula grid has replaced it.
 *
 * Conversion usually leaves the core `Widget\Grid\Container` on the page even
 * after a Nebula grid has taken over its job, because the container is added by
 * a controller rather than by layout XML and so cannot always be removed from
 * the outside. This suppresses it, and a Nebula grid being present anywhere on
 * the page is the signal that it is redundant.
 *
 * The exception is a container that is itself the Nebula host. Several manager
 * pages subclass a core container and render a Nebula grid from inside it, so
 * blanking them takes the replacement down along with the thing it replaced, and
 * the page comes back empty with nothing in any log. That is now decided by what
 * the container actually rendered rather than by naming classes: this used to
 * carry a hard-coded exception for the agreement manager, which is exactly the
 * kind of list that goes stale the next time someone converts a page. Rating hit
 * it the moment its grid was converted.
 */
class RemoveLegacyGridBlocks
{
    /** Root class of the Nebula grid template, and so the marker for its output. */
    private const GRID_MARKER = 'class="nebula-grid"';

    /**
     * @param \Magento\Backend\Block\Widget\Grid\Container $subject
     * @param string $result
     * @return string
     */
    public function afterToHtml(Container $subject, string $result): string
    {
        // The container rendered the Nebula grid itself, so it is the new page
        // rather than a leftover of the old one.
        if (str_contains($result, self::GRID_MARKER)) {
            return $result;
        }

        foreach ($subject->getLayout()->getAllBlocks() as $block) {
            if ($block instanceof Grid) {
                return '';
            }
        }

        return $result;
    }
}
