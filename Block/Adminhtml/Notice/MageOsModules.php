<?php

declare(strict_types=1);

namespace Nebula\Core\Block\Adminhtml\Notice;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\Module\ModuleListInterface;

/**
 * The notice on every admin page while MageOS_* modules are enabled.
 *
 * Renders nothing once they are disabled, since the list comes from the enabled modules.
 */
class MageOsModules extends Template
{
    private const PREFIX = 'MageOS_';

    /**
     * @var string
     */
    protected $_template = 'Nebula_Core::notice/mageos-modules.phtml';

    /**
     * @var string[]|null
     */
    private ?array $modules = null;

    /**
     * @param \Magento\Backend\Block\Template\Context $context
     * @param \Magento\Framework\Module\ModuleListInterface $moduleList
     * @param array $data
     */
    public function __construct(
        Context $context,
        private readonly ModuleListInterface $moduleList,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * @return string[]
     */
    public function getModules(): array
    {
        if ($this->modules === null) {
            $names = array_filter(
                $this->moduleList->getNames(),
                static fn (string $name): bool => str_starts_with($name, self::PREFIX)
            );
            sort($names);
            $this->modules = array_values($names);
        }

        return $this->modules;
    }

    /**
     * @return string
     */
    public function getDisableCommand(): string
    {
        return 'bin/magento module:disable ' . implode(' ', $this->getModules());
    }

    /**
     * @return string
     */
    protected function _toHtml()
    {
        return $this->getModules() === [] ? '' : parent::_toHtml();
    }
}
