<?php

declare(strict_types=1);

namespace Nebula\ThemeSwitcher\Bridge;

use Magento\Backend\App\Action\Context;
use Magento\Framework\App\ResponseInterface;
use Magento\Newsletter\Controller\Adminhtml\Template\Index as CoreIndex;
use Nebula\Theme\Controller\Adminhtml\Newsletter\Template\Index;
use Nebula\ThemeSwitcher\Helper\Config;

/**
 * Replaces Nebula_Theme's Newsletter Templates controller via preference.
 *
 * Nebula's page draws the grid from layout and never adds core's grid block, so under a legacy admin theme the
 * page was empty. There core's own action runs, including its `?ajax` grid reload.
 */
class NewsletterTemplateIndex extends Index
{
    public function __construct(
        Context $context,
        private readonly Config $config
    ) {
        parent::__construct($context);
    }

    /**
     * Both actions render into the response and return nothing, so the response is the result.
     *
     * @return ResponseInterface
     */
    public function execute()
    {
        if (!$this->config->isNebulaActive()) {
            CoreIndex::execute();
        } else {
            parent::execute();
        }

        return $this->getResponse();
    }
}
