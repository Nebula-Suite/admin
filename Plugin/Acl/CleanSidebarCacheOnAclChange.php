<?php

declare(strict_types=1);

namespace Nebula\Core\Plugin\Acl;

use Magento\Framework\Acl\Data\CacheInterface as AclDataCache;
use Nebula\Core\Model\Menu\SidebarCache;

/**
 * The two places Magento changes what an administrator may reach — saving a role's
 * resources and moving a user to another role — both end by cleaning the ACL data
 * cache. Hooking that rather than the two controllers means a third path added later
 * is covered without anyone remembering this file exists.
 */
class CleanSidebarCacheOnAclChange
{
    public function __construct(
        private readonly SidebarCache $sidebarCache,
    ) {
    }

    /**
     * @param bool $result
     * @return bool
     */
    public function afterClean(AclDataCache $subject, $result)
    {
        $this->sidebarCache->clean();

        return $result;
    }
}
