<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Model\EntityType;

/**
 * The single source of truth mapping a template's `orig_template_code` to the
 * var-builder entity type it needs for a real-record preview.
 *
 * Keys are the actual Magento/Mage-OS registered template ids (from each
 * module's etc/email_templates.xml); values are the aliases registered in
 * VarBuilderRegistry (etc/di.xml). Both the preview controller AND the editor's
 * record-picker (via the config blob) resolve through this one map, so the two
 * can never drift — a mismatch here is exactly what left real order templates
 * (e.g. sales_email_order_guest_template) unrecognised and falling back to
 * synthesized array data that fatals on a full object-graph template.
 */
class TemplateEntityTypes
{
    /** @var array<string, string> orig_template_code => var-builder entity type */
    public const MAP = [
        // Order
        'sales_email_order_template' => 'order',
        'sales_email_order_guest_template' => 'order',
        'sales_email_order_comment_template' => 'order',
        'sales_email_order_comment_guest_template' => 'order',
        // Invoice
        'sales_email_invoice_template' => 'invoice',
        'sales_email_invoice_guest_template' => 'invoice',
        'sales_email_invoice_comment_template' => 'invoice',
        'sales_email_invoice_comment_guest_template' => 'invoice',
        // Shipment
        'sales_email_shipment_template' => 'shipment',
        'sales_email_shipment_guest_template' => 'shipment',
        'sales_email_shipment_comment_template' => 'shipment',
        'sales_email_shipment_comment_guest_template' => 'shipment',
        // Credit memo
        'sales_email_creditmemo_template' => 'creditmemo',
        'sales_email_creditmemo_guest_template' => 'creditmemo',
        'sales_email_creditmemo_comment_template' => 'creditmemo',
        'sales_email_creditmemo_comment_guest_template' => 'creditmemo',
        // New customer account
        'customer_create_account_email_template' => 'customer_account_new',
        'customer_create_account_email_confirmation_template' => 'customer_account_new',
        'customer_create_account_email_confirmed_template' => 'customer_account_new',
        'customer_create_account_email_no_password_template' => 'customer_account_new',
        // Password reset
        'customer_password_forgot_email_template' => 'customer_password_reset',
        'customer_password_remind_email_template' => 'customer_password_reset',
        'customer_password_reset_password_template' => 'customer_password_reset',
    ];

    /**
     * The admin ACL each entity type's REAL data sits behind. A real-record preview or
     * record search must additionally hold this permission — `Magento_Email::template`
     * alone must never expose customer/sales records. `null` (or an unmapped type) means
     * no extra permission is required (nothing sensitive to load).
     *
     * @var array<string, string> entity type => admin ACL resource id
     */
    public const ACL = [
        'order' => 'Magento_Sales::sales_order',
        'invoice' => 'Magento_Sales::sales_invoice',
        'shipment' => 'Magento_Sales::shipment',
        'creditmemo' => 'Magento_Sales::sales_creditmemo',
        'customer_account_new' => 'Magento_Customer::manage',
        'customer_password_reset' => 'Magento_Customer::manage',
    ];

    /** The admin ACL guarding an entity type's real data, or null if none is required. */
    public function aclResource(string $entityType): ?string
    {
        return self::ACL[$entityType] ?? null;
    }

    /** Resolve an orig_template_code to its var-builder entity type, or '' if none. */
    public function resolve(?string $origTemplateCode): string
    {
        if ($origTemplateCode === null || $origTemplateCode === '') {
            return '';
        }

        return self::MAP[$origTemplateCode] ?? '';
    }

    /**
     * The full map, for the editor config blob so the record picker resolves
     * client-side against the same table.
     *
     * @return array<string, string>
     */
    public function map(): array
    {
        return self::MAP;
    }
}
