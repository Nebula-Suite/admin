<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Model\Customer;

use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Model\AuthenticationInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;
use Nebula\Passkey\Api\V1\Data\CustomerCredentialInterface;
use Nebula\Passkey\Model\Customer\AccountShareScope;
use Nebula\Passkey\Model\Customer\CustomerAccountGuard;

/**
 * What a valid assertion is still not allowed to do.
 *
 * A passkey proves possession of an authenticator. Everything else a password login checks, this
 * has to check too, because the password step is exactly what a passkey replaces and none of the
 * surrounding refusals come along with it:
 * `Magento\Customer\Model\AccountManagement\Authenticate::execute()` refuses a locked account and
 * an unconfirmed one BEFORE it looks at the password.
 *
 * The third refusal has no counterpart in the password flow, because that flow cannot get it wrong:
 * it looks a customer up by email in the current website, so a customer belonging to another
 * website is simply never found. Passkey login starts from a credential rather than an email, and a
 * credential knows which website it was made on, so the check has to be written down.
 *
 * The oracle is the guard's own decision. Driving a real login would observe the symptom and would
 * pass even if the guard were being handed the wrong customer.
 */
class CustomerAccountGuardTest extends TestCase
{
    /**
     * The control. Without it, a guard that refused everything would satisfy every other test here
     * while making passkey sign-in impossible for everyone.
     */
    public function testAdmitsAHealthyCustomer(): void
    {
        $this->guard()->assertMayAuthenticate($this->customer(), $this->credential());

        $this->addToAssertionCount(1);
    }

    public function testRefusesALockedAccount(): void
    {
        $this->expectException(LocalizedException::class);

        $this->guard(locked: true)->assertMayAuthenticate($this->customer(), $this->credential());
    }

    /**
     * `getConfirmation()` holds the outstanding key and is null once the account is confirmed, so a
     * value here on an install that requires confirmation means the account was never completed.
     */
    public function testRefusesAnUnconfirmedAccount(): void
    {
        $this->expectException(LocalizedException::class);

        $this->guard(confirmationRequired: true)
            ->assertMayAuthenticate($this->customer(confirmation: 'abc123'), $this->credential());
    }

    /**
     * A customer row can carry a stale confirmation key on an install that later turned the
     * requirement off. Refusing on the column alone would lock those people out of a feature they
     * had been using, which is why the flag is consulted as well.
     */
    public function testAdmitsAnUnconfirmedAccountWhereConfirmationIsNotRequired(): void
    {
        $this->guard(confirmationRequired: false)
            ->assertMayAuthenticate($this->customer(confirmation: 'stale-key'), $this->credential());

        $this->addToAssertionCount(1);
    }

    /**
     * The one with no equivalent in the password flow. With accounts scoped per website the same
     * address is two different people on two websites, so honouring a credential across that
     * boundary signs in the wrong one.
     *
     * The customer here is on the CURRENT website and only the credential is not, which is what
     * isolates this check from the one below. A mutation run caught the first version of this: it
     * put both the customer and the credential on website 1 against a current website of 2, so the
     * customer check alone accounted for it and deleting the credential check changed nothing.
     */
    public function testRefusesACredentialRegisteredOnAnotherWebsite(): void
    {
        $this->expectException(LocalizedException::class);

        $this->guard(shareGlobal: false, currentWebsiteId: 1)
            ->assertMayAuthenticate($this->customer(websiteId: 1), $this->credential(websiteId: 2));
    }

    /**
     * The mirror of the case above, and a separate check rather than the same one: a credential
     * stamped with this website but owned by a customer belonging to another is the shape a
     * credential row would take if it were tampered with or a customer were moved between websites.
     */
    public function testRefusesACustomerBelongingToAnotherWebsite(): void
    {
        $this->expectException(LocalizedException::class);

        $this->guard(shareGlobal: false, currentWebsiteId: 1)
            ->assertMayAuthenticate($this->customer(websiteId: 2), $this->credential(websiteId: 1));
    }

    /**
     * With accounts shared globally there is one account across every website, so a credential made
     * on either is this customer's and the website check must NOT fire. Without this, turning
     * sharing on would break passkey sign-in for every multi-website merchant.
     */
    public function testIgnoresTheWebsiteWhenAccountsAreSharedGlobally(): void
    {
        $this->guard(shareGlobal: true, currentWebsiteId: 2)
            ->assertMayAuthenticate($this->customer(websiteId: 1), $this->credential(websiteId: 1));

        $this->addToAssertionCount(1);
    }

    public function testRefusesACustomerThatWasNeverLoaded(): void
    {
        $this->expectException(LocalizedException::class);

        $this->guard()->assertMayAuthenticate($this->customer(id: null), $this->credential());
    }

    /**
     * Every refusal says the same thing. A storefront form that answered "this account is locked"
     * for one address and "not confirmed" for another has told an attacker which addresses have
     * accounts and what state they are in, which is a disclosure the password form does not make.
     */
    public function testEveryRefusalGivesTheSameAnswer(): void
    {
        $messages = [];

        foreach (
            [
            fn () => $this->guard(locked: true)
                ->assertMayAuthenticate($this->customer(), $this->credential()),
            fn () => $this->guard(confirmationRequired: true)
                ->assertMayAuthenticate($this->customer(confirmation: 'abc'), $this->credential()),
            fn () => $this->guard(shareGlobal: false, currentWebsiteId: 1)
                ->assertMayAuthenticate($this->customer(websiteId: 1), $this->credential(websiteId: 2)),
            ] as $refusal
        ) {
            try {
                $refusal();
                $this->fail('Expected the guard to refuse.');
            } catch (LocalizedException $e) {
                $messages[] = $e->getMessage();
            }
        }

        $this->assertCount(
            1,
            array_unique($messages),
            'The refusals differ from each other, which tells an attacker which one fired.'
        );
    }

    private function guard(
        bool $locked = false,
        bool $confirmationRequired = false,
        bool $shareGlobal = true,
        int $currentWebsiteId = 1
    ): CustomerAccountGuard {
        $authentication = $this->createStub(AuthenticationInterface::class);
        $authentication->method('isLocked')->willReturn($locked);

        $store = $this->createStub(Store::class);
        $store->method('getWebsiteId')->willReturn($currentWebsiteId);

        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $scope = $this->createStub(AccountShareScope::class);
        $scope->method('isGlobal')->willReturn($shareGlobal);
        $scope->method('isConfirmationRequired')->willReturn($confirmationRequired);

        return new CustomerAccountGuard($authentication, $storeManager, $scope);
    }

    private function customer(
        ?int $id = 42,
        ?string $confirmation = null,
        int $websiteId = 1
    ): CustomerInterface {
        $customer = $this->createStub(CustomerInterface::class);
        $customer->method('getId')->willReturn($id);
        $customer->method('getConfirmation')->willReturn($confirmation);
        $customer->method('getWebsiteId')->willReturn($websiteId);

        return $customer;
    }

    private function credential(int $websiteId = 1): CustomerCredentialInterface
    {
        $credential = $this->createStub(CustomerCredentialInterface::class);
        $credential->method('getWebsiteId')->willReturn($websiteId);
        $credential->method('getCustomerId')->willReturn(42);

        return $credential;
    }
}
