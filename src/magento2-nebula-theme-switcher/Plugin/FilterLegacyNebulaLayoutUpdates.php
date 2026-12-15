<?php

declare(strict_types=1);

namespace Nebula\ThemeSwitcher\Plugin;

use Magento\Framework\View\Layout\Element;
use Magento\Framework\View\Model\Layout\Merge;
use Nebula\ThemeSwitcher\Helper\Config;

/**
 * Removes Nebula-only admin layout replacements when a legacy admin theme is active.
 *
 * Nebula ships module-level admin layout updates that replace stock grids and forms
 * with Nebula blocks. Those updates still load when the active theme is switched to
 * Magento/backend or MageOS, which leaves Nebula markup on the page without Nebula
 * styling. Filter them out before Magento merges handle updates in legacy mode.
 */
class FilterLegacyNebulaLayoutUpdates
{
    private const HANDLE_MARKERS = [
        'Nebula\\Grid\\Block\\Grid',
        'Nebula\\Form\\Block\\',
        'Nebula\\Form\\Plugin\\InjectFormLayout',
        'nebula_eav_form',
    ];

    public function __construct(
        private readonly Config $config
    ) {}

    public function afterGetFileLayoutUpdatesXml(
        Merge $subject,
        Element $result
    ): Element {
        if ($this->config->isNebulaActive()) {
            return $result;
        }

        $nodesToRemove = [];

        foreach ($result->children() as $updateNode) {
            $updateXml = $updateNode->asXML();
            if ($updateXml === false || !$this->shouldRemoveUpdate((string) $updateNode['id'], $updateXml)) {
                continue;
            }

            $domNode = dom_import_simplexml($updateNode);
            if ($domNode !== false) {
                $nodesToRemove[] = $domNode;
            }
        }

        foreach ($nodesToRemove as $node) {
            $parentNode = $node->parentNode;
            if ($parentNode !== null) {
                $parentNode->removeChild($node);
            }
        }

        return $result;
    }

    private function shouldRemoveUpdate(string $handleId, string $updateXml): bool
    {
        if ($handleId === 'nebula_eav_form') {
            return true;
        }

        foreach (self::HANDLE_MARKERS as $marker) {
            if (str_contains($updateXml, $marker)) {
                return true;
            }
        }

        return false;
    }
}
