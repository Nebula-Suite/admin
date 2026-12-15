<?php

declare(strict_types=1);

namespace Nebula\ThemeSwitcher\Plugin;

use Magento\Catalog\Controller\Adminhtml\Product\Attribute\Edit;
use Magento\Catalog\Model\ResourceModel\Eav\AttributeFactory;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Message\ManagerInterface as MessageManagerInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\Result\PageFactory;
use Nebula\Form\Plugin\FixAttributeEditController;
use Nebula\ThemeSwitcher\Helper\Config;

/**
 * Replaces Nebula\Form\Plugin\FixAttributeEditController via preference.
 *
 * The original never calls core's `execute()`, so in legacy mode core's attribute page ran without its
 * own controller. There it has to run.
 */
class BridgeFixAttributeEditController extends FixAttributeEditController
{
    public function __construct(
        AttributeFactory $attributeFactory,
        EavConfig $eavConfig,
        Registry $registry,
        MessageManagerInterface $messageManager,
        RedirectFactory $redirectFactory,
        PageFactory $pageFactory,
        private readonly Config $config
    ) {
        parent::__construct($attributeFactory, $eavConfig, $registry, $messageManager, $redirectFactory, $pageFactory);
    }

    public function aroundExecute(Edit $subject, callable $proceed): mixed
    {
        if (!$this->config->isNebulaActive()) {
            return $proceed();
        }

        return parent::aroundExecute($subject, $proceed);
    }
}
