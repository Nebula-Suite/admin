<?php

declare(strict_types=1);

namespace Nebula\Theme\Plugin\Catalog;

use Magento\Backend\Model\View\Result\RedirectFactory;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Controller\Adminhtml\Product\Save;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Message\ManagerInterface;
use Nebula\Theme\Model\Product\SaveGuard\SectionPreserverInterface;

/**
 * Before core saves a product from the Nebula form, puts back the stored data of every section that did not render.
 *
 * Only Nebula's form is touched (it posts `nebula_form_id`), so core's form, the API and imports keep core's rules.
 * A section that rendered posts its name in `nebula_sections[]` and is taken as sent.
 */
class PreserveUnrenderedProductSections
{
    /**
     * @param \Magento\Catalog\Api\ProductRepositoryInterface $productRepository
     * @param \Magento\Framework\Message\ManagerInterface $messageManager
     * @param \Magento\Backend\Model\View\Result\RedirectFactory $redirectFactory
     * @param array<string, \Nebula\Theme\Model\Product\SaveGuard\SectionPreserverInterface> $preservers keyed by section
     */
    public function __construct(
        private readonly ProductRepositoryInterface $productRepository,
        private readonly ManagerInterface $messageManager,
        private readonly RedirectFactory $redirectFactory,
        private readonly array $preservers = []
    ) {
    }

    /**
     * @param \Magento\Catalog\Controller\Adminhtml\Product\Save $subject
     * @param callable $proceed
     * @return \Magento\Framework\Controller\ResultInterface
     */
    public function aroundExecute(Save $subject, callable $proceed): ResultInterface
    {
        $request = $subject->getRequest();
        $productId = (int) $request->getParam('id');
        if (!$request instanceof Http || $request->getPost('nebula_form_id') === null || $productId === 0) {
            return $proceed();
        }

        $storeId = (int) $request->getParam('store', 0);
        try {
            $stored = $this->productRepository->getById($productId, false, $storeId, true);
        } catch (NoSuchEntityException) {
            return $proceed();
        }

        $rendered = array_map('strval', (array) ($request->getPost('nebula_sections') ?? []));
        try {
            foreach ($this->preservers as $section => $preserver) {
                if ($preserver instanceof SectionPreserverInterface && !in_array($section, $rendered, true)) {
                    $preserver->preserve($stored, $request);
                }
            }
        } catch (LocalizedException $refusal) {
            $this->messageManager->addErrorMessage($refusal->getMessage());

            return $this->redirectFactory->create()
                ->setPath('catalog/*/edit', ['id' => $productId, 'store' => $storeId, '_current' => true]);
        }

        return $proceed();
    }
}
