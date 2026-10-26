<?php

declare(strict_types=1);

namespace Nebula\Core\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class MenuPosition implements OptionSourceInterface
{
    public const SIDEBAR = 'sidebar';
    public const TOP = 'top';

    /**
     * Native-Magento icon-above-label rail with flyout submenus.
     *
     * Named `magento`, not `rail`, on purpose: ConfigNavPosition::RAIL already
     * means "collapsible strip" for the *config-page* section nav, a different
     * field and a different behaviour. Two `RAIL` constants meaning different
     * layouts would be a maintenance trap.
     */
    public const MAGENTO = 'magento';

    public function toOptionArray(): array
    {
        return [
            ['value' => self::SIDEBAR, 'label' => __('Sidebar (left)')],
            ['value' => self::TOP, 'label' => __('Top (horizontal)')],
            ['value' => self::MAGENTO, 'label' => __('Magento rail (icon + label)')],
        ];
    }
}
