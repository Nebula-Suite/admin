<?php

declare(strict_types=1);

namespace Nebula\Core\Api\V1;

/**
 * Supplies live count badges for admin sidebar menu items (e.g. a pending count
 * on "Pending Reviews"). Generic: a provider returns a map of menu-item id →
 * count, and the Nebula menu renders a badge on any item that has one. Bind
 * providers into the Menu block's `badgeProviders` argument via di.xml.
 */
interface MenuBadgeProviderInterface
{
    /**
     * @return array<string, int> menu item id => badge count (omit zero/empty)
     */
    public function getBadges(): array;
}
