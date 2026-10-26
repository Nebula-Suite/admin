<?php

declare(strict_types=1);

namespace Nebula\ThemeSwitcher\Plugin;

use Magento\Backend\Model\View\Result\Page;
use Magento\Customer\Controller\Adminhtml\Group\NewAction;
use Nebula\Form\Plugin\RemoveCustomerGroupEditBlock;
use Nebula\ThemeSwitcher\Helper\Config;

/**
 * Replaces Nebula\Form\Plugin\RemoveCustomerGroupEditBlock via preference.
 *
 * In legacy mode core's customer group form is the only one on the page, so its block stays.
 */
class BridgeRemoveCustomerGroupEditBlock extends RemoveCustomerGroupEditBlock
{
    public function __construct(
        private readonly Config $config
    ) {
    }

    public function afterExecute(NewAction $subject, Page $result): Page
    {
        if (!$this->config->isNebulaActive()) {
            return $result;
        }

        return parent::afterExecute($subject, $result);
    }
}
