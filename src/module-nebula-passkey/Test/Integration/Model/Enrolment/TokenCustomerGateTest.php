<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Integration\Model\Enrolment;

use Magento\Authorization\Model\UserContextInterface;
use Magento\Customer\Test\Fixture\Customer as CustomerFixture;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use Nebula\Passkey\Model\Enrolment\TokenCustomerGate;
use Nebula\Passkey\Model\Totp\TotpSecretStorage;
use PHPUnit\Framework\TestCase;

/**
 * The gate against a real customer, real config and the real TOTP table.
 */
#[AppArea('webapi_rest')]
#[DbIsolation(true)]
class TokenCustomerGateTest extends TestCase
{
    private const CUSTOMER = UserContextInterface::USER_TYPE_CUSTOMER;

    #[Config('nebula_passkey/frontend/enforce_enrolment', 1, 'website', 'base')]
    #[Config('nebula_passkey/frontend/enforce_grace_days', 0, 'website', 'base')]
    #[DataFixture(CustomerFixture::class, as: 'customer')]
    public function testACustomerWithoutAFactorIsRefusedOnceGraceIsOver(): void
    {
        $refusal = $this->gate()->refusal(self::CUSTOMER, $this->customerId());

        $this->assertNotNull($refusal);
        $this->assertStringContainsString('passkey/account_enrolment', (string) $refusal);
    }

    #[Config('nebula_passkey/frontend/enforce_enrolment', 1, 'website', 'base')]
    #[Config('nebula_passkey/frontend/enforce_grace_days', 14, 'website', 'base')]
    #[DataFixture(CustomerFixture::class, as: 'customer')]
    public function testACustomerInGraceGoesAhead(): void
    {
        $this->assertNull($this->gate()->refusal(self::CUSTOMER, $this->customerId()));
    }

    #[Config('nebula_passkey/frontend/enforce_enrolment', 1, 'website', 'base')]
    #[Config('nebula_passkey/frontend/enforce_grace_days', 0, 'website', 'base')]
    #[Config('nebula_passkey/frontend/enforce_exempt_groups', '1', 'website', 'base')]
    #[DataFixture(CustomerFixture::class, ['group_id' => 1], as: 'customer')]
    public function testAnExemptGroupGoesAhead(): void
    {
        $this->assertNull($this->gate()->refusal(self::CUSTOMER, $this->customerId()));
    }

    #[DataFixture(CustomerFixture::class, as: 'customer')]
    public function testNothingIsRefusedWhenEnforcementIsOffAndThereIsNoAuthenticatorApp(): void
    {
        $this->assertNull($this->gate()->refusal(self::CUSTOMER, $this->customerId()));
    }

    #[DataFixture(CustomerFixture::class, as: 'customer')]
    public function testAConfirmedAuthenticatorAppIsRefusedWithoutEnforcement(): void
    {
        $customerId = $this->customerId();
        $this->confirmTotp($customerId);

        $refusal = $this->gate()->refusal(self::CUSTOMER, $customerId);

        $this->assertNotNull($refusal);
        $this->assertStringContainsString('customer/account/login', (string) $refusal);
    }

    #[DataFixture(CustomerFixture::class, as: 'customer')]
    public function testAnUnconfirmedAuthenticatorAppGoesAhead(): void
    {
        $customerId = $this->customerId();
        Bootstrap::getObjectManager()->get(TotpSecretStorage::class)
            ->startEnrolment($customerId, 'JBSWY3DPEHPK3PXP');

        $this->assertNull($this->gate()->refusal(self::CUSTOMER, $customerId));
    }

    /**
     * @return \Nebula\Passkey\Model\Enrolment\TokenCustomerGate
     */
    private function gate(): TokenCustomerGate
    {
        return Bootstrap::getObjectManager()->create(TokenCustomerGate::class);
    }

    /**
     * @return int
     */
    private function customerId(): int
    {
        return (int) DataFixtureStorageManager::getStorage()->get('customer')->getId();
    }

    /**
     * @param int $customerId
     * @return void
     */
    private function confirmTotp(int $customerId): void
    {
        $storage = Bootstrap::getObjectManager()->get(TotpSecretStorage::class);
        $storage->startEnrolment($customerId, 'JBSWY3DPEHPK3PXP');
        $storage->confirm($customerId, (int) floor(time() / 30));
    }
}
