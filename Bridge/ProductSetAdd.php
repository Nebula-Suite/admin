<?php

declare(strict_types=1);

namespace Nebula\ThemeSwitcher\Bridge;

use Magento\Backend\App\Action\Context;
use Magento\Catalog\Controller\Adminhtml\Product\Set\Add as CoreAdd;
use Magento\Framework\Registry;
use Magento\Framework\View\Result\PageFactory;
use Nebula\Theme\Controller\Adminhtml\Product\Set\Add;
use Nebula\ThemeSwitcher\Helper\Config;

/**
 * Replaces Nebula_Theme's New Attribute Set controller via preference.
 *
 * Nebula's page builds a Nebula form block, which renders without its styles or scripts under a legacy admin
 * theme. There core's own action runs.
 */
class ProductSetAdd extends Add
{
    public function __construct(
        Context $context,
        Registry $coreRegistry,
        PageFactory $resultPageFactory,
        private readonly Config $config
    ) {
        parent::__construct($context, $coreRegistry, $resultPageFactory);
    }

    /**
     * @return \Magento\Backend\Model\View\Result\Page
     */
    public function execute()
    {
        if (!$this->config->isNebulaActive()) {
            return CoreAdd::execute();
        }

        return parent::execute();
    }
}
