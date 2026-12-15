<?php

declare(strict_types=1);

namespace Nebula\Core\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * Where the Configuration page's section menu sits.
 *
 * Three placements of one menu, not three menus: the markup is the same in all
 * three and only its placement changes, so the choice costs a CSS branch rather
 * than an implementation. See docs-repo:nebula-admin/modernization/OPEN-WAVES.md D24.
 */
class ConfigNavPosition implements OptionSourceInterface
{
    /** A fixed left column. What the admin has always done. */
    public const SIDEBAR = 'sidebar';

    /** The same column, collapsible to a strip carrying the section name. */
    public const RAIL = 'rail';

    /** No column: a dropdown behind a button beside the scope picker. */
    public const TOOLBAR = 'toolbar';

    public function toOptionArray(): array
    {
        return [
            ['value' => self::SIDEBAR, 'label' => __('Sidebar (fixed left column)')],
            ['value' => self::RAIL, 'label' => __('Rail (collapsible left column)')],
            ['value' => self::TOOLBAR, 'label' => __('Toolbar (dropdown beside the scope picker)')],
        ];
    }
}
