<?php

declare(strict_types=1);

namespace Nebula\Passkey\Block\Customer;

use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Nebula\Passkey\Model\Enrolment\CurrentCustomerStatus;

/**
 * Tells the customer why they are on the enrolment page, and whether they may still postpone it.
 */
class EnrolmentNotice extends Template
{
    /**
     * @param \Magento\Framework\View\Element\Template\Context $context
     * @param \Nebula\Passkey\Model\Enrolment\CurrentCustomerStatus $status
     * @param array<string, mixed> $data
     */
    public function __construct(
        Context $context,
        private readonly CurrentCustomerStatus $status,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * @return bool
     */
    public function isRequired(): bool
    {
        return $this->status->get()->isRequired();
    }

    /**
     * @return bool
     */
    public function canPostpone(): bool
    {
        return $this->status->get()->isInGrace();
    }

    /**
     * @return int
     */
    public function getDaysLeft(): int
    {
        return $this->status->get()->daysLeft($this->status->now());
    }

    /**
     * @return string
     */
    public function getSkipUrl(): string
    {
        return $this->getUrl('nebulapasskey/account_enrolment/skip');
    }
}
