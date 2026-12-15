<?php

declare(strict_types=1);

namespace Nebula\ThemeSwitcher\Controller\Adminhtml\Theme;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Exception\LocalizedException;
use Magento\Theme\Model\ResourceModel\Theme\CollectionFactory;
use Nebula\ThemeSwitcher\Model\ActiveThemeWriter;

class ThemeSwitch extends Action
{
    public function __construct(
        Context $context,
        private readonly ActiveThemeWriter $activeThemeWriter,
        private readonly CollectionFactory $themeCollectionFactory
    ) {
        parent::__construct($context);
    }

    public function execute(): Redirect
    {
        $resultRedirect = $this->resultRedirectFactory->create();
        $resultRedirect->setRefererOrBaseUrl();

        try {
            $themeCode = (string) $this->getRequest()->getParam('theme');

            if ($themeCode === '') {
                $this->messageManager->addErrorMessage(__('Theme parameter is required.'));
                return $resultRedirect;
            }

            $themeCollection = $this->themeCollectionFactory->create();
            $themeCollection->addFieldToFilter('area', 'adminhtml')
                            ->addFieldToFilter('code', $themeCode);

            $theme = $themeCollection->getFirstItem();

            if (!$theme->getId()) {
                $this->messageManager->addErrorMessage(__('Theme not found: %1', $themeCode));
                return $resultRedirect;
            }

            $this->activeThemeWriter->write((string) $theme->getCode());

            $this->messageManager->addSuccessMessage(
                __('Admin theme switched to %1.', $theme->getThemeTitle() ?: $theme->getCode())
            );
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage(__('Error switching theme: %1', $e->getMessage()));
        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage(__('Unexpected error occurred while switching theme.'));
        }

        return $resultRedirect;
    }

    protected function _isAllowed(): bool
    {
        return $this->_authorization->isAllowed('Magento_Config::config');
    }
}
