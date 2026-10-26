<?php

declare(strict_types=1);

namespace Nebula\Core\Block\Config\Form\Field;

use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\MediaStorage\Model\File\Storage as MediaStorage;
use Magento\MediaStorage\Model\File\Storage\Flag;
use Nebula\Core\Api\V1\AdminThemeStateInterface;
use Nebula\Core\Block\Config\Form\Field;

/**
 * Nebula replacement for Magento_MediaStorage's Synchronize renderer.
 * Vanilla relies on Prototype + RequireJS, both stripped from the
 * Nebula admin — bound to nebulaMediaSync Alpine factory instead.
 */
class MediaSynchronize extends Field
{
    /**
     * The only Nebula-specific thing here is the template: this block and Magento's differ in
     * what they render, not in what they do. So standing down is choosing the other template,
     * and the Prototype-based one is correct again under a theme that still loads Prototype.
     */
    private const NEBULA_TEMPLATE = 'Nebula_Core::config/media-synchronize.phtml';
    private const STOCK_TEMPLATE = 'Magento_MediaStorage::system/config/system/storage/media/synchronize.phtml';

    public function __construct(
        \Magento\Backend\Block\Template\Context $context,
        private readonly MediaStorage $fileStorage,
        AdminThemeStateInterface $themeState,
        array $data = []
    ) {
        parent::__construct($context, $themeState, $data);
        $this->setTemplate($themeState->isNebulaRendering() ? self::NEBULA_TEMPLATE : self::STOCK_TEMPLATE);
    }

    public function render(AbstractElement $element): string
    {
        $element->unsScope()->unsCanUseWebsiteValue()->unsCanUseDefaultValue();

        return parent::render($element);
    }

    protected function _getElementHtml(AbstractElement $element): string
    {
        return $this->_toHtml();
    }

    public function getSyncUrl(): string
    {
        return $this->getUrl('*/system_config_system_storage/synchronize');
    }

    public function getStatusUrl(): string
    {
        return $this->getUrl('*/system_config_system_storage/status');
    }

    public function isInitiallyRunning(): bool
    {
        return (int) $this->fileStorage->getSyncFlag()->getState() === Flag::STATE_RUNNING;
    }
}
