<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Model\Variables;

/**
 * The per-entity-type catalog of template variables offered to the builder's
 * variable picker AND the conditional `when` autocomplete.
 *
 * The set mirrors the vars each of Magento's real senders (and the framework's
 * auto-added extras) actually puts on the wire for that email — see the
 * matching Model/Vars/Builder/*VarBuilder classes, which reproduce those same
 * transport arrays for the real-record preview. This is the "ground truth"
 * baseline; a specific template's own declared `@vars`
 * (`orig_template_variables`) are merged on top of it by the Builder block via
 * {@see TemplateVariableCatalog}, so an author sees BOTH the entity's standard
 * variables and any custom ones the template itself declares.
 *
 * Every entry is `{code, label, group}`. Booleans (e.g.
 * `order_data.is_not_virtual`) are included so a `{{depend}}`/`{{if}}`
 * condition can suggest them.
 */
class VariableProvider
{
    /**
     * @return array<int, array{code: string, label: string, group: string}>
     */
    public function forEntityType(?string $entityType): array
    {
        $common = array_merge($this->storeVariables(), $this->customerVariables());

        $variables = match ($entityType) {
            'order' => array_merge($common, $this->orderVariables()),
            'invoice' => array_merge($common, $this->orderVariables(), [
                ['code' => 'invoice.increment_id', 'label' => 'Invoice number', 'group' => 'Invoice'],
            ]),
            'shipment' => array_merge($common, $this->orderVariables(), [
                ['code' => 'shipment.increment_id', 'label' => 'Shipment number', 'group' => 'Shipment'],
            ]),
            'creditmemo' => array_merge($common, $this->orderVariables(), [
                ['code' => 'creditmemo.increment_id', 'label' => 'Credit memo number', 'group' => 'Credit Memo'],
            ]),
            'customer_account_new' => array_merge($this->storeVariables(), $this->customerAccountVariables()),
            // The reset link itself is provided by the email layout (a
            // {{layout}} handle), not a variable the author references by code —
            // so only the customer + store baseline is offered here.
            'customer_password_reset' => $common,
            default => $common,
        };

        return $this->dedupeByCode($variables);
    }

    /**
     * Store/branding variables Magento's email layout adds to every template.
     *
     * @return array<int, array{code: string, label: string, group: string}>
     */
    private function storeVariables(): array
    {
        return [
            ['code' => 'store_email', 'label' => 'Store email', 'group' => 'Store'],
            ['code' => 'store_phone', 'label' => 'Store phone', 'group' => 'Store'],
            ['code' => 'store_hours', 'label' => 'Store hours', 'group' => 'Store'],
            ['code' => 'logo_url', 'label' => 'Logo URL', 'group' => 'Store'],
            ['code' => 'logo_alt', 'label' => 'Logo alt text', 'group' => 'Store'],
        ];
    }

    /**
     * @return array<int, array{code: string, label: string, group: string}>
     */
    private function customerVariables(): array
    {
        return [
            ['code' => 'customer.name', 'label' => 'Customer name', 'group' => 'Customer'],
            ['code' => 'customer.email', 'label' => 'Customer email', 'group' => 'Customer'],
        ];
    }

    /**
     * @return array<int, array{code: string, label: string, group: string}>
     */
    private function customerAccountVariables(): array
    {
        return array_merge($this->customerVariables(), [
            ['code' => 'customer.firstname', 'label' => 'Customer first name', 'group' => 'Customer'],
            ['code' => 'customer.lastname', 'label' => 'Customer last name', 'group' => 'Customer'],
            ['code' => 'back_url', 'label' => 'Account back link', 'group' => 'Customer'],
        ]);
    }

    /**
     * The vars OrderSender::prepareTemplate() puts on a transactional order
     * email — including the BOOLEAN `order_data.is_not_virtual`, which the
     * flagship order-confirmation starter's `{{depend}}` blocks branch on.
     *
     * @return array<int, array{code: string, label: string, group: string}>
     */
    private function orderVariables(): array
    {
        return [
            ['code' => 'order.increment_id', 'label' => 'Order number', 'group' => 'Order'],
            ['code' => 'order.grand_total', 'label' => 'Grand total', 'group' => 'Order'],
            ['code' => 'order.created_at', 'label' => 'Order date', 'group' => 'Order'],
            ['code' => 'created_at_formatted', 'label' => 'Order date (formatted)', 'group' => 'Order'],
            ['code' => 'order.customer_name', 'label' => 'Customer name', 'group' => 'Order'],
            ['code' => 'formattedBillingAddress', 'label' => 'Billing address', 'group' => 'Order'],
            ['code' => 'formattedShippingAddress', 'label' => 'Shipping address', 'group' => 'Order'],
            ['code' => 'payment_html', 'label' => 'Payment details', 'group' => 'Order'],
            ['code' => 'order.shipping_description', 'label' => 'Shipping method', 'group' => 'Order'],
            [
                'code' => 'order_data.is_not_virtual',
                'label' => 'Order is physical (has shipment)',
                'group' => 'Order',
            ],
            ['code' => 'order_data.email_customer_note', 'label' => 'Customer note', 'group' => 'Order'],
            ['code' => 'order_data.frontend_status_label', 'label' => 'Order status', 'group' => 'Order'],
        ];
    }

    /**
     * @param array<int, array{code: string, label: string, group: string}> $variables
     * @return array<int, array{code: string, label: string, group: string}>
     */
    private function dedupeByCode(array $variables): array
    {
        $seen = [];
        $result = [];
        foreach ($variables as $variable) {
            if (isset($seen[$variable['code']])) {
                continue;
            }
            $seen[$variable['code']] = true;
            $result[] = $variable;
        }

        return $result;
    }
}
