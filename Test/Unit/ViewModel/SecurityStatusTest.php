<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\ViewModel;

use Magento\Authorization\Model\UserContextInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\UrlInterface;
use PHPUnit\Framework\TestCase;
use Nebula\Passkey\Api\V1\AdminCredentialRepositoryInterface;
use Nebula\Passkey\Api\V1\CustomerCredentialRepositoryInterface;
use Nebula\Passkey\Model\Totp\RecoveryCodes;
use Nebula\Passkey\Model\Totp\TotpSecretStorage;
use Nebula\Passkey\ViewModel\SecurityStatus;

/**
 * What the sign-in security section on a user or customer form is allowed to show.
 *
 * Two decisions carry weight, and both are about what is NOT offered.
 *
 * WHOSE RECORD IS THIS. On your own, the section links to the page where you manage your own
 * authenticators. On somebody else's, it does not, because nobody can enrol on another person's
 * behalf: a WebAuthn ceremony is bound to the browser performing it. Getting this backwards would
 * put a button on screen that either does nothing useful or enrols the wrong person's device.
 *
 * MAY THIS ADMIN REVOKE. Revocation is gated on its own ACL resource rather than on whoever can
 * open the user form, because stripping every administrator's passkey puts the install back on
 * passwords.
 */
class SecurityStatusTest extends TestCase
{
    private const ME = 7;
    private const SOMEBODY_ELSE = 42;

    /**
     * The control. Your own record offers the self-service link, which is the whole affordance this
     * section was added for.
     */
    public function testYourOwnRecordIsRecognised(): void
    {
        $this->assertTrue($this->securityStatus()->isOwnAdminRecord(self::ME));
    }

    public function testSomebodyElsesRecordIsNotYours(): void
    {
        $this->assertFalse($this->securityStatus()->isOwnAdminRecord(self::SOMEBODY_ELSE));
    }

    /**
     * A user being created has no id yet. That is neither your record nor anyone else's, and
     * treating it as yours would offer a self-service link from a form that has never been saved.
     */
    public function testAnUnsavedRecordBelongsToNobody(): void
    {
        $this->assertFalse($this->securityStatus()->isOwnAdminRecord(0));
    }

    /**
     * The case the `!== 0` guard actually exists for, and the one a mutation run found untested.
     *
     * `UserContextInterface::getUserId()` returns null where there is no authenticated user, which
     * casts to 0. Without the guard, `0 === 0` is true and an unsaved form in an unauthenticated
     * context claims to be the viewer's own record, offering a self-service link to nobody in
     * particular. Every other test here has a real user id, so removing the guard changed nothing
     * any of them could see.
     */
    public function testAnUnsavedRecordIsNotYoursEvenWithNoAuthenticatedUser(): void
    {
        $this->assertFalse(
            $this->securityStatus(currentUserId: null)->isOwnAdminRecord(0),
            'with no signed-in user, an unsaved record must still belong to nobody'
        );
    }

    /**
     * Counting must not run against id zero. An unsaved form would otherwise ask the repository for
     * "everything belonging to customer 0", and on a repository that answered loosely that is a
     * count of somebody else's credentials shown on a blank form.
     */
    public function testNothingIsCountedForAnUnsavedRecord(): void
    {
        $status = $this->securityStatus(adminPasskeys: 3, customerPasskeys: 3, recoveryCodes: 3, twoStep: true);

        $this->assertSame(0, $status->countAdminPasskeys(0));
        $this->assertSame(0, $status->countCustomerPasskeys(0));
        $this->assertSame(0, $status->countCustomerRecoveryCodes(0));
        $this->assertFalse($status->customerHasTwoStep(0));
    }

    public function testReportsWhatTheSubjectActuallyHas(): void
    {
        $status = $this->securityStatus(adminPasskeys: 2, customerPasskeys: 4, recoveryCodes: 6, twoStep: true);

        $this->assertSame(2, $status->countAdminPasskeys(self::SOMEBODY_ELSE));
        $this->assertSame(4, $status->countCustomerPasskeys(self::SOMEBODY_ELSE));
        $this->assertSame(6, $status->countCustomerRecoveryCodes(self::SOMEBODY_ELSE));
        $this->assertTrue($status->customerHasTwoStep(self::SOMEBODY_ELSE));
    }

    /**
     * The revoke controls are gated on `revoke_others`, not on whoever can reach the form. An admin
     * who may edit users but not revoke credentials must not be shown the buttons at all: an action
     * that appears and then refuses is worse than one that was never offered.
     */
    public function testRevokeIsOfferedOnlyToSomebodyAllowedToRevoke(): void
    {
        $this->assertTrue($this->securityStatus(mayRevoke: true)->mayRevoke());
        $this->assertFalse($this->securityStatus(mayRevoke: false)->mayRevoke());
    }

    /**
     * And it is THAT resource, not the one that lets somebody manage their own. Asserted on the
     * string, because the two differ by a few characters and swapping them would hand every
     * administrator the ability to strip everyone else's credentials.
     */
    public function testTheRevokeCheckNamesTheNarrowerResource(): void
    {
        $asked = [];

        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturnCallback(
            static function (mixed $resource) use (&$asked) {
                $asked[] = (string) $resource;
                return true;
            }
        );

        $this->securityStatus(authorization: $authorization)->mayRevoke();

        $this->assertSame(['Nebula_Passkey::revoke_others'], $asked);
    }

    private function securityStatus(
        int $adminPasskeys = 0,
        int $customerPasskeys = 0,
        int $recoveryCodes = 0,
        bool $twoStep = false,
        bool $mayRevoke = true,
        ?AuthorizationInterface $authorization = null,
        ?int $currentUserId = self::ME
    ): SecurityStatus {
        $adminRepo = $this->createStub(AdminCredentialRepositoryInterface::class);
        $adminRepo->method('countByAdminUserId')->willReturn($adminPasskeys);

        $customerRepo = $this->createStub(CustomerCredentialRepositoryInterface::class);
        $customerRepo->method('countByCustomerId')->willReturn($customerPasskeys);

        $storage = $this->createStub(TotpSecretStorage::class);
        $storage->method('isConfirmed')->willReturn($twoStep);

        $codes = $this->createStub(RecoveryCodes::class);
        $codes->method('countRemaining')->willReturn($recoveryCodes);

        if ($authorization === null) {
            $authorization = $this->createStub(AuthorizationInterface::class);
            $authorization->method('isAllowed')->willReturn($mayRevoke);
        }

        $userContext = $this->createStub(UserContextInterface::class);
        $userContext->method('getUserId')->willReturn($currentUserId);

        $url = $this->createStub(UrlInterface::class);
        $url->method('getUrl')->willReturn('https://example.test/');

        $formKey = $this->createStub(FormKey::class);
        $formKey->method('getFormKey')->willReturn('key');

        return new SecurityStatus(
            $adminRepo,
            $customerRepo,
            $storage,
            $codes,
            $authorization,
            $userContext,
            $url,
            $formKey
        );
    }
}
