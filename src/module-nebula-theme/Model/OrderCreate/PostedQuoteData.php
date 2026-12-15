<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\OrderCreate;

use Magento\Framework\App\RequestInterface;
use Magento\Sales\Model\AdminOrder\Create as OrderCreate;

/**
 * Applies the order-create form's in-progress data to the admin quote.
 *
 * Why this exists
 * ---------------
 * The Nebula create-order page renders native Account, Billing and Shipping
 * panels that hold their values client-side and post them only on Submit. The
 * legacy page instead fired a loadArea AJAX call on every field edit, which
 * persisted each change to the quote as it happened.
 *
 * That difference broke every other button on the page. Add to Order, Get
 * shipping rates, qty changes and method selection all post their own small
 * payload to a PRG controller and then re-render from the quote. Since the quote
 * had never received the address, the re-render came back with the address fields
 * empty: the user lost everything they had typed. Rate collection had the same
 * cause from the other side, running against an address that was not there yet
 * and finding no rate.
 *
 * So every order-create PRG now carries the panels' current values (the TS side
 * does that in postOrderCreateForm) and calls this class first, before doing its
 * own work. The quote then always reflects what is on screen.
 *
 * Deliberately NOT validating
 * ---------------------------
 * `setIsValidate()` is left alone (false). These posts happen mid-edit, when the
 * address is legitimately incomplete, and a half-filled address must be storable.
 * Validation belongs to Submit, which is the only action that has to produce a
 * complete order.
 *
 * The sequence mirrors Magento's own `_processActionData`
 * (Sales\Controller\Adminhtml\Order\Create): import the posted data, init the
 * rule data and the billing address, then apply the shipping-as-billing flag,
 * which has to come after billing exists because it clones from it.
 */
class PostedQuoteData
{
    public function __construct(
        private readonly OrderCreate $orderCreate
    ) {
    }

    /**
     * Import whatever the form posted into the quote. Safe to call with a partial
     * or empty payload: importPostData() only acts on the keys it is given.
     *
     * @param RequestInterface $request
     * @return void
     */
    public function apply(RequestInterface $request): void
    {
        $order = $request->getPost('order');
        if (is_array($order) && $order !== []) {
            $this->orderCreate->importPostData($order);
        }

        $this->orderCreate->initRuleData();

        // Virtual quotes have no shipping address to init or sync.
        if ($this->orderCreate->getQuote()->isVirtual()) {
            return;
        }

        // Needed for the clone inside setShippingAsBilling().
        $this->orderCreate->getBillingAddress();

        $syncFlag = $request->getPost('shipping_as_billing');
        if ($syncFlag !== null) {
            $this->orderCreate->setShippingAsBilling((int) $syncFlag);
        }
    }
}
