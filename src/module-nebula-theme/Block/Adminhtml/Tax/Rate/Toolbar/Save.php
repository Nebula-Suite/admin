<?php

declare(strict_types=1);

namespace Nebula\Theme\Block\Adminhtml\Tax\Rate\Toolbar;

use Magento\Framework\View\Element\AbstractBlock;
use Magento\Tax\Block\Adminhtml\Rate\Form as RateForm;

class Save extends \Magento\Tax\Block\Adminhtml\Rate\Toolbar\Save
{
    /**
     * @var string
     */
    protected $_template = 'Nebula_Theme::tax/rate/save.phtml';

    protected function _prepareLayout()
    {
        $this->getFormBlock();

        return $this;
    }

    public function getHeaderText(): string
    {
        return (string) ($this->viewVar('header') ?? $this->getData('header') ?? '');
    }

    /**
     * Read a value the controller passed with `assign()`.
     *
     * `Magento\Tax\Controller\Adminhtml\Rate\Edit` (and `Add`) hand this block its form and its
     * header with `->assign('form', ...)`, and `assign()` writes `$_viewVars`, which is what the
     * template engine extracts into template scope. It does NOT write block data.
     *
     * This block read `getData('form')` until 2026-08-21, so it got null every time and
     * `getRenderedFormHtml()` returned an empty string. The page rendered its toolbar over a blank
     * panel: no fields, no `#rate-form`, nothing to save. Silent, because an empty string is a
     * perfectly good return value.
     *
     * `getData()` is still consulted as a fallback, for any caller that does set block data.
     *
     * @param string $key
     * @return mixed
     */
    private function viewVar(string $key): mixed
    {
        return $this->_viewVars[$key] ?? null;
    }

    public function getFormBlock(): ?AbstractBlock
    {
        $form = $this->viewVar('form') ?? $this->getData('form');
        if (!$form instanceof AbstractBlock) {
            return null;
        }

        if ($form instanceof RateForm) {
            $form->setShowLegend(false);
        }

        return $form;
    }

    public function getRenderedFormHtml(): string
    {
        $form = $this->getFormBlock();

        return $form ? $form->toHtml() : '';
    }

    public function getBackUrl(): string
    {
        return $this->getUrl('tax/*/');
    }

    public function getDeleteUrl(): string
    {
        return $this->getUrl(
            'tax/*/delete',
            ['rate' => (int) $this->getRequest()->getParam('rate')]
        );
    }

    public function isEditMode(): bool
    {
        return (int) $this->getRequest()->getParam('rate') > 0;
    }
}
