<?php

declare(strict_types=1);

namespace Nebula\Media\Block\Adminhtml;

/**
 * Block for the standalone Media Gallery page.
 *
 * It exists only to hand the page template the same config the modal gets, plus
 * the `standalone` flag that tells the component it owns its own lifecycle.
 * {@see Assets} is the sibling that injects the modal into every admin page.
 */
class Gallery extends Assets
{
    /**
     * The page renders the browser itself, so the global modal's assets are the
     * ones already on the page — this block only needs the config.
     */
    public function getConfigJson(): string
    {
        $config = json_decode(parent::getConfigJson(), true);
        $config = is_array($config) ? $config : [];
        $config['standalone'] = true;

        return (string) json_encode($config);
    }
}
