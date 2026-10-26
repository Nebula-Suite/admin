<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Customer;

use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Finding a customer, without telling anyone whether one was found.
 *
 * The storefront login form is reachable by anybody, so "unknown email" and "known email" must be
 * indistinguishable from outside. Both answer null here, and callers turn null into the same empty
 * `allowCredentials` list a known customer with no passkeys would get.
 */
class CustomerLoader
{
    public function __construct(
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly StoreManagerInterface $storeManager,
        private readonly AccountShareScope $accountShareScope
    ) {
    }

    public function findById(int $customerId): ?CustomerInterface
    {
        try {
            return $this->customerRepository->getById($customerId);
        } catch (NoSuchEntityException | LocalizedException $e) {
            return null;
        }
    }

    /**
     * Look an email up in the scope it belongs to.
     *
     * With accounts shared globally there is one row per address. With accounts per-website there
     * is one per address PER WEBSITE, so the website has to be part of the lookup or the repository
     * returns whichever row it happens to find first, which is a different person.
     */
    public function findByEmail(string $email): ?CustomerInterface
    {
        if ($email === '') {
            return null;
        }

        try {
            $websiteId = $this->accountShareScope->isGlobal()
                ? null
                : (int) $this->storeManager->getStore()->getWebsiteId();

            return $this->customerRepository->get($email, $websiteId);
        } catch (NoSuchEntityException | LocalizedException $e) {
            return null;
        }
    }
}
