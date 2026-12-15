<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Model\Enrolment;

use Magento\Authorization\Model\UserContextInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Url;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Passkey\Model\Enrolment\EnrolmentConfig;
use Nebula\Passkey\Model\Enrolment\EnrolmentRequirement;
use Nebula\Passkey\Model\Enrolment\EnrolmentStatus;
use Nebula\Passkey\Model\Enrolment\TokenCustomerGate;
use Nebula\Passkey\Model\Totp\TotpSecretStorage;
use PHPUnit\Framework\TestCase;

/**
 * Who the REST and GraphQL gate blocks.
 */
class TokenCustomerGateTest extends TestCase
{
    private const CUSTOMER = UserContextInterface::USER_TYPE_CUSTOMER;

    public function testACustomerPastGraceIsBlocked(): void
    {
        $this->assertNotNull($this->gate(new EnrolmentStatus(true))->refusal(self::CUSTOMER, 5));
    }

    public function testACustomerInGraceIsNotBlocked(): void
    {
        $this->assertNull($this->gate(new EnrolmentStatus(true, time() + 86400))->refusal(self::CUSTOMER, 5));
    }

    public function testACustomerWhoDoesNotHaveToEnrolIsNotBlocked(): void
    {
        $this->assertNull($this->gate(new EnrolmentStatus(false))->refusal(self::CUSTOMER, 5));
    }

    public function testACustomerWithAnAuthenticatorAppIsRefusedEvenWithEnforcementOff(): void
    {
        $refusal = $this->gate(new EnrolmentStatus(false), enforced: false, totpConfirmed: true)
            ->refusal(self::CUSTOMER, 5);

        $this->assertNotNull($refusal);
        $this->assertStringContainsString('customer/account/login', (string) $refusal);
    }

    public function testThePastGraceRefusalPointsToTheEnrolmentPage(): void
    {
        $refusal = $this->gate(new EnrolmentStatus(true))->refusal(self::CUSTOMER, 5);

        $this->assertStringContainsString('nebulapasskey/account_enrolment', (string) $refusal);
    }

    public function testOtherUserTypesAreNeverBlocked(): void
    {
        $gate = $this->gate(new EnrolmentStatus(true), totpConfirmed: true);

        $this->assertNull($gate->refusal(UserContextInterface::USER_TYPE_ADMIN, 5));
        $this->assertNull($gate->refusal(UserContextInterface::USER_TYPE_INTEGRATION, 5));
        $this->assertNull($gate->refusal(UserContextInterface::USER_TYPE_GUEST, null));
        $this->assertNull($gate->refusal(null, null));
    }

    public function testNothingIsLoadedWhenEnforcementIsOff(): void
    {
        $customers = $this->createMock(CustomerRepositoryInterface::class);
        $customers->expects($this->never())->method('getById');

        $gate = $this->gate(new EnrolmentStatus(true), enforced: false, customers: $customers);

        $this->assertNull($gate->refusal(self::CUSTOMER, 5));
    }

    public function testAVanishedCustomerIsNotBlocked(): void
    {
        $customers = $this->createStub(CustomerRepositoryInterface::class);
        $customers->method('getById')->willThrowException(new NoSuchEntityException());

        $gate = $this->gate(new EnrolmentStatus(true), customers: $customers);

        $this->assertNull($gate->refusal(self::CUSTOMER, 5));
    }

    public function testTheRefusalsHaveRowsInEveryShippedLocale(): void
    {
        $messages = [
            'A second factor is required for this account. Set up a passkey or an authenticator app'
                . ' on the storefront, then sign in again: %1',
            'This account is protected by an authenticator app, which an API token cannot verify.'
                . ' Sign in on the storefront instead: %1',
        ];

        foreach (['nl_NL', 'de_DE', 'fr_FR'] as $locale) {
            $rows = [];
            $handle = fopen(dirname(__DIR__, 4) . '/i18n/' . $locale . '.csv', 'r');
            while (($row = fgetcsv($handle, escape: '')) !== false) {
                $rows[$row[0]] = $row[1] ?? '';
            }
            fclose($handle);

            foreach ($messages as $message) {
                $this->assertNotSame('', $rows[$message] ?? '', $locale . ' lacks: ' . $message);
                $this->assertStringContainsString('%1', $rows[$message], $locale . ' drops the URL placeholder');
            }
        }
    }

    private function gate(
        EnrolmentStatus $status,
        bool $enforced = true,
        ?CustomerRepositoryInterface $customers = null,
        bool $totpConfirmed = false
    ): TokenCustomerGate {
        $requirement = $this->createStub(EnrolmentRequirement::class);
        $requirement->method('evaluate')->willReturn($status);

        if ($customers === null) {
            $customer = $this->createStub(CustomerInterface::class);
            $customer->method('getGroupId')->willReturn(1);
            $customers = $this->createStub(CustomerRepositoryInterface::class);
            $customers->method('getById')->willReturn($customer);
        }

        $config = $this->createStub(EnrolmentConfig::class);
        $config->method('isEnforced')->willReturn($enforced);

        $store = $this->createStub(StoreInterface::class);
        $store->method('getWebsiteId')->willReturn(1);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $totpSecrets = $this->createStub(TotpSecretStorage::class);
        $totpSecrets->method('isConfirmed')->willReturn($totpConfirmed);

        $url = $this->createStub(Url::class);
        $url->method('getUrl')->willReturnArgument(0);

        return new TokenCustomerGate($requirement, $customers, $config, $storeManager, $totpSecrets, $url);
    }
}
