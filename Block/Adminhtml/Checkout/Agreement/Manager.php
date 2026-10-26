<?php

declare(strict_types=1);

namespace Nebula\Theme\Block\Adminhtml\Checkout\Agreement;

use Magento\CheckoutAgreements\Block\Adminhtml\Agreement;
use Nebula\Form\Block\Form;
use Nebula\Grid\Block\Grid;

class Manager extends Agreement
{
    protected $_template = 'Nebula_Theme::checkout/agreement/manager.phtml';
    private readonly \Magento\Framework\Registry $nebulaRegistry;

    /**
     * `$_coreRegistry` was read from the parent, which has never declared it — neither
     * `Magento\\Backend\\Block\\Widget\\Grid\\Container` nor anything above it. Reading it fataled the page
     * ("Undefined property"), and phpstan had the error baselined, so the analysis knew and the
     * suppression is what kept it quiet. Injected properly here instead.
     */
    public function __construct(
        \Magento\Backend\Block\Widget\Context $context,
        \Magento\Framework\Registry $registry,
        array $data = []
    ) {
        $this->nebulaRegistry = $registry;
        parent::__construct($context, $data);
    }

    protected function _construct()
    {
        parent::_construct();
        $this->removeButton('add');
    }

    public function getCreateUrl(): string
    {
        return $this->getUrl('nebula/agreement/new');
    }

    public function getGridHtml(): string
    {
        $block = $this->getLayout()->createBlock(
            Grid::class,
            'nebula.checkout.agreement.grid',
            ['data' => ['grid_id' => 'agreement_listing']]
        );

        return $block ? $block->toHtml() : '';
    }

    public function getFormHtml(): string
    {
        if (!$this->shouldOpenModal()) {
            return '';
        }

        $block = $this->getLayout()->createBlock(Form::class, 'nebula.checkout.agreement.form');
        if ($block === false) {
            return '';
        }

        $block->setData('form_id', 'checkout_agreement_edit');

        return $block->toHtml();
    }

    public function shouldOpenModal(): bool
    {
        return in_array($this->getRequest()->getActionName(), ['edit', 'new'], true);
    }

    public function shouldRedirectOnClose(): bool
    {
        /** @var \Magento\Framework\App\Request\Http $request */
        $request = $this->getRequest();
        $fullActionName = (string) $request->getFullActionName();

        return $this->shouldOpenModal() && str_starts_with($fullActionName, 'nebula_agreement_');
    }

    public function isEditing(): bool
    {
        return (int) $this->getRequest()->getParam('id') > 0;
    }

    public function getIndexUrl(): string
    {
        return $this->getUrl('nebula/agreement/index');
    }

    public function getNewUrl(): string
    {
        return $this->getUrl('nebula/agreement/new');
    }

    public function getEditUrlTemplate(): string
    {
        return $this->getUrl('nebula/agreement/edit', ['id' => '__ID__']);
    }

    public function getRouteBasePath(): string
    {
        $path = (string) parse_url($this->getNewUrl(), PHP_URL_PATH);

        return (string) preg_replace('#/new/.*$#', '/', $path);
    }

    public function getLegacyRouteBasePath(): string
    {
        $path = (string) parse_url($this->getUrl('checkout/agreement/edit'), PHP_URL_PATH);

        return (string) preg_replace('#/edit/.*$#', '/', $path);
    }

    public function getCurrentLoadUrl(): string
    {
        if (!$this->shouldOpenModal()) {
            return '';
        }

        if ($this->isEditing()) {
            return $this->getUrl('nebula/agreement/edit', ['id' => (int) $this->getRequest()->getParam('id')]);
        }

        return $this->getNewUrl();
    }

    public function getDeleteUrl(): string
    {
        if (!$this->isEditing()) {
            return '';
        }

        return $this->getUrl('nebula/agreement/delete', ['id' => (int) $this->getRequest()->getParam('id')]);
    }

    public function getModalTitle(): string
    {
        return $this->isEditing()
            ? (string) __('Edit Condition')
            : (string) __('Add New Condition');
    }

    public function getModalDescription(): string
    {
        if (!$this->isEditing()) {
            return (string) __('Create terms and conditions without leaving the listing view.');
        }

        $name = $this->getCurrentAgreementName();

        return $name !== ''
            ? (string) __('Editing condition %1.', $name)
            : (string) __('Update this condition without leaving the listing view.');
    }

    private function getCurrentAgreementName(): string
    {
        $agreement = $this->nebulaRegistry->registry('checkout_agreement');

        if ($agreement === null || !$agreement->getId()) {
            return '';
        }

        return (string) $agreement->getName();
    }
}
