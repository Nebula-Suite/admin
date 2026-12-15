<?php

declare(strict_types=1);

namespace Nebula\Core\Observer;

use Magento\Framework\App\Config\Value;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Nebula\Core\Model\Menu\SidebarCache;

/**
 * Any menu item may declare dependsOnConfig, so any config path can change what the
 * sidebar should show. Narrowing this to known paths would mean reading every
 * menu.xml in the install, including ones not written yet, so a changed value of any
 * kind drops the rendered sidebar.
 */
class CleanSidebarCacheOnConfigChange implements ObserverInterface
{
    public function __construct(
        private readonly SidebarCache $sidebarCache,
    ) {
    }

    public function execute(Observer $observer): void
    {
        $configValue = $observer->getEvent()->getData('config_data');

        if (!$configValue instanceof Value || !$configValue->isValueChanged()) {
            return;
        }

        $this->sidebarCache->clean();
    }
}
