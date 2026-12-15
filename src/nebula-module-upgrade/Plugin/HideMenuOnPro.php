<?php

declare(strict_types=1);

namespace Nebula\Upgrade\Plugin;

use Magento\Backend\Model\Menu\Item;
use Nebula\Core\Model\Edition;

/**
 * Drops the "Free vs Pro" System menu entry on a Pro install.
 */
class HideMenuOnPro
{
    private const MENU_ID = 'Nebula_Upgrade::features';

    public function __construct(private readonly Edition $edition)
    {
    }

    /**
     * @param Item $subject
     * @param bool $result
     * @return bool
     */
    public function afterIsDisabled(Item $subject, bool $result): bool
    {
        return $result || ($subject->getId() === self::MENU_ID && $this->edition->isPro());
    }
}
