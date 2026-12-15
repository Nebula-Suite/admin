<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel\OrderCreate;

use Magento\Backend\Model\Session\Quote as QuoteSession;
use Magento\Customer\Model\ResourceModel\Group\CollectionFactory as GroupCollectionFactory;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Data source for the native Account panel (create-order rebuild, R1).
 *
 * Supplies the current account field values and the customer-group options so
 * the template renders its own 2-col Nebula inputs instead of the legacy Widget
 * form. Values come from the admin quote (same source the Summary rail uses),
 * so nothing depends on the legacy Account block internals.
 *
 * The rendered input names are the exact legacy names
 * (order[account][...]) so the existing Save/importPostData path is untouched.
 */
class AccountForm implements ArgumentInterface
{
    private const FIELD_PREFIX = 'order[account]';

    public function __construct(
        private readonly QuoteSession $quoteSession,
        private readonly GroupCollectionFactory $groupCollectionFactory
    ) {
    }

    /**
     * Current account values (empty strings when no customer is loaded yet).
     *
     * @return array{email:string, group_id:string, firstname:string, lastname:string}
     */
    public function getValues(): array
    {
        $quote = $this->quoteSession->getQuote();

        return [
            'email' => (string) $quote->getCustomerEmail(),
            'group_id' => (string) $quote->getCustomerGroupId(),
            'firstname' => (string) $quote->getCustomerFirstname(),
            'lastname' => (string) $quote->getCustomerLastname(),
        ];
    }

    /**
     * Customer-group options for the select.
     *
     * @return list<array{value:string, label:string}>
     */
    public function getGroupOptions(): array
    {
        $collection = $this->groupCollectionFactory->create();
        $options = [];
        foreach ($collection as $group) {
            $options[] = [
                'value' => (string) $group->getId(),
                'label' => (string) $group->getCode(),
            ];
        }

        return $options;
    }

    /** The exact legacy input name for an account field. */
    public function getFieldName(string $field): string
    {
        return self::FIELD_PREFIX . '[' . $field . ']';
    }
}
