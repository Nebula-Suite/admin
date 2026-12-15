<?php

declare(strict_types=1);

namespace Nebula\Theme\Controller\Adminhtml\OrderCreate;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\ResultFactory;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Model\AdminOrder\Create as OrderCreate;
use Nebula\Theme\Model\OrderCreate\PostedQuoteData;

/**
 * Nebula order-create: add the products chosen in the nebulaSelection picker to
 * the admin quote, then redirect (PRG) back to the order-create page.
 *
 * Replaces the legacy loadArea('items') AJAX add. It reuses the core quote logic
 * (AdminOrder\Create::addProduct) and reads the picker's `links` payload
 * (item[i][id], item[i][qty]) plus the Configure dialog's choices, which are
 * core's own add-to-cart fields (item[i][super_attribute], [bundle_option], ...).
 * Redirecting (rather than forwarding to processData) keeps a clean URL and
 * makes a refresh safe — no resubmit.
 *
 * Rows are added one at a time rather than through addProducts(), which keys by
 * product id: the same configurable twice with different options is two rows.
 */
class AddProducts extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_Sales::create';

    /** The add-to-cart fields the Configure dialog posts; anything else in a row is ignored. */
    private const BUY_REQUEST_FIELDS = ['super_attribute', 'bundle_option', 'bundle_option_qty', 'super_group', 'links', 'options'];

    public function __construct(
        Context $context,
        private readonly OrderCreate $orderCreate,
        private readonly PostedQuoteData $postedQuoteData,
        private readonly CollectionFactory $productCollectionFactory
    ) {
        parent::__construct($context);
    }

    public function execute(): Redirect
    {
        /** @var Redirect $redirect */
        $redirect = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);
        $redirect->setPath('sales/order_create/index');

        $rows = $this->getRequest()->getPost('item');
        if (!is_array($rows) || $rows === []) {
            $this->messageManager->addWarningMessage(__('No products were selected.'));
            return $redirect;
        }

        // Picker `links` payload plus the dialog's choices → one buy request per row.
        $requests = [];
        foreach ($rows as $row) {
            $productId = (int) ($row['id'] ?? 0);
            if ($productId <= 0) {
                continue;
            }
            $qty = isset($row['qty']) ? (float) $row['qty'] : 1.0;
            $request = ['qty' => $qty > 0 ? $qty : 1.0];
            foreach (self::BUY_REQUEST_FIELDS as $field) {
                if (isset($row[$field]) && is_array($row[$field])) {
                    $request[$field] = $this->scalars($row[$field]);
                }
            }
            $requests[] = [$productId, $request];
        }

        if ($requests === []) {
            $this->messageManager->addWarningMessage(__('No products were selected.'));
            return $redirect;
        }

        try {
            // Carry the form's in-progress values into the quote first, so this
            // round trip cannot discard the user's address (see PostedQuoteData).
            $this->postedQuoteData->apply($this->getRequest());

            $names = $this->names(array_column($requests, 0));
            $added = 0;
            foreach ($requests as [$productId, $request]) {
                try {
                    $this->orderCreate->addProduct($productId, $request);
                    $added++;
                } catch (LocalizedException $e) {
                    $this->messageManager->addErrorMessage(
                        __('%1: %2', $names[$productId] ?? $productId, $e->getMessage())
                    );
                }
            }

            // Collect rates here too, so the Shipping Method panel already has its
            // options when the page comes back. Rates need both an address and
            // items, and this is the first moment both exist, so the separate
            // "Get shipping rates" trip was pure ceremony: the user paid a page
            // reload just to reach the state this request could already produce.
            // No method is selected yet, so shipping prices at 0 for now, which is
            // exactly what the summary should show until one is picked.
            if (!$this->orderCreate->getQuote()->isVirtual()) {
                $this->orderCreate->collectShippingRates();
            }

            $this->orderCreate->saveQuote();
            if ($added > 0) {
                $this->messageManager->addSuccessMessage(__('%1 product(s) were added to the order.', $added));
            }
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        } catch (\Throwable $e) {
            $this->messageManager->addErrorMessage(
                __('Could not add the selected products to the order.')
            );
        }

        return $redirect;
    }

    /**
     * Keeps only strings and numbers, two levels deep: the shape of every field core reads from a buy request
     * (a date option is the deepest, options[id][year]).
     *
     * @param array<mixed> $value
     * @param int $depth
     * @return array<int|string, mixed>
     */
    private function scalars(array $value, int $depth = 0): array
    {
        $clean = [];
        foreach ($value as $key => $item) {
            if (is_scalar($item)) {
                $clean[$key] = (string) $item;
            } elseif (is_array($item) && $depth < 1) {
                $clean[$key] = $this->scalars($item, $depth + 1);
            }
        }

        return $clean;
    }

    /**
     * @param int[] $productIds
     * @return array<int, string> product names by id, for naming a row that could not be added
     */
    private function names(array $productIds): array
    {
        $collection = $this->productCollectionFactory->create()
            ->addAttributeToSelect('name')
            ->addIdFilter(array_unique($productIds));
        $names = [];
        foreach ($collection as $product) {
            $names[(int) $product->getId()] = (string) $product->getName();
        }

        return $names;
    }
}
