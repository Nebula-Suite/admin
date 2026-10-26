<?php

declare(strict_types=1);

namespace Nebula\Theme\Controller\Adminhtml\Agreement;

use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Session;
use Magento\CheckoutAgreements\Controller\Adminhtml\Agreement;
use Magento\CheckoutAgreements\Model\Agreement as AgreementModel;
use Magento\CheckoutAgreements\Model\AgreementFactory;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Registry;
use Magento\Framework\View\LayoutFactory;
use Magento\Framework\View\Result\PageFactory;
use Nebula\Form\Block\Form as NebulaForm;
use Nebula\Theme\Block\Adminhtml\Checkout\Agreement\Manager;
use Nebula\Form\Model\Form\SavePipeline;

/**
 * RUNTIME COUPLING: Magento_CheckoutAgreements. Documented here because the manifest no longer
 * hints it: `magento/module-checkout-agreements` was one of ten inert `magento/module-*` requires
 * dropped on 2026-09-18 (Nebula-Admin#214). Every one of the ten already arrives with
 * `magento/product-community-edition`, so the requires guaranteed nothing a CE project did not
 * have, while claiming the admin theme cannot be installed without PayPal, reviews and MSI.
 *
 * What the require never guaranteed is the part that matters: a merchant can switch the module
 * OFF with its files still present, and no Composer constraint prevents that. This class extends
 * core's `Agreement` controller and resolves `CheckoutAgreementsRepositoryInterface`, so it fatals
 * when the module is disabled. Same coupling in `Delete`, `Model\DataProvider\AgreementGridProvider`,
 * `Model\DataProvider\CheckoutAgreementProvider` and `Block\Adminhtml\Checkout\Agreement\Manager`.
 *
 * The caveat the decision kept on the record: the CE guarantee does not hold for a project
 * assembled from individual Magento modules, or on Adobe Commerce. There the package is not pulled
 * in for free any more, which is why this note names the dependency rather than only removing it.
 */
abstract class AbstractAgreement extends Agreement
{
    public function __construct(
        Context $context,
        Registry $coreRegistry,
        protected readonly PageFactory $resultPageFactory,
        protected readonly LayoutFactory $layoutFactory,
        protected readonly JsonFactory $resultJsonFactory,
        protected readonly Session $backendSession,
        protected readonly AgreementFactory $agreementFactory,
        protected readonly SavePipeline $savePipeline
    ) {
        parent::__construct($context, $coreRegistry);
    }

    protected function createPage(string $title): \Magento\Backend\Model\View\Result\Page
    {
        $resultPage = $this->resultPageFactory->create();
        $resultPage->setActiveMenu('Nebula_Menu::stores_terms_conditions')
            ->addBreadcrumb(__('Stores'), __('Stores'))
            ->addBreadcrumb(__('Settings'), __('Settings'))
            ->addBreadcrumb(__('Terms and Conditions'), __('Terms and Conditions'));
        $resultPage->getConfig()->getTitle()->prepend(__('Terms and Conditions'));
        $resultPage->getConfig()->getTitle()->prepend($title);
        $resultPage->addContent($resultPage->getLayout()->createBlock(Manager::class));

        return $resultPage;
    }

    protected function initAgreement(bool $required = false): ?AgreementModel
    {
        $agreementId = (int) $this->getRequest()->getParam('id');
        $agreement = $this->agreementFactory->create();

        if ($agreementId > 0) {
            $agreement->load($agreementId);
            if (!$agreement->getId()) {
                return null;
            }
        } elseif ($required) {
            return null;
        }

        $data = $this->backendSession->getAgreementData(true);
        if (is_array($data) && $data !== []) {
            $agreement->setData($data);
        }

        $this->registerValue('checkout_agreement', $agreement);

        return $agreement;
    }

    protected function renderFormHtml(): string
    {
        $layout = $this->layoutFactory->create();
        /** @var NebulaForm|false $block */
        $block = $layout->createBlock(NebulaForm::class, 'nebula.checkout.agreement.form');
        if ($block === false) {
            return '';
        }

        $block->setData('form_id', 'checkout_agreement_edit');

        return $block->toHtml();
    }

    protected function createFormPayload(bool $isEditing, ?string $name = null): array
    {
        $description = $isEditing
            ? (string) __('Editing condition %1.', $name ?: __('selected record'))
            : (string) __('Create terms and conditions without leaving the listing view.');

        return [
            'success' => true,
            'isEditing' => $isEditing,
            'title' => $isEditing ? (string) __('Edit Condition') : (string) __('Add New Condition'),
            'description' => $description,
            'html' => $this->renderFormHtml(),
            'loadUrl' => $isEditing
                ? $this->getUrl('nebula/agreement/edit', ['id' => (int) $this->getRequest()->getParam('id')])
                : $this->getUrl('nebula/agreement/new'),
            'deleteUrl' => $isEditing
                ? $this->getUrl('nebula/agreement/delete', ['id' => (int) $this->getRequest()->getParam('id')])
                : '',
        ];
    }

    protected function isAjaxRequest(): bool
    {
        return strtolower((string) $this->getRequest()->getHeader('X-Requested-With')) === 'xmlhttprequest';
    }

    protected function registerValue(string $key, mixed $value): void
    {
        if ($this->_coreRegistry->registry($key) !== null) {
            $this->_coreRegistry->unregister($key);
        }

        $this->_coreRegistry->register($key, $value);
    }
}
