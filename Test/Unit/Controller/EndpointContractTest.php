<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Controller;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Which passkey endpoints may waive CSRF validation, pinned.
 *
 * Every controller in this module implemented `CsrfAwareActionInterface` returning `true`, which
 * is a blanket "skip the form key". For the two login endpoints that is correct and necessary:
 * they are reached before there is a session, so there is no form key to present and nothing a
 * cross-site request could ride on. For the four management endpoints it was plain CSRF. They run
 * under an administrator's live session, and two of them change state, so any page that admin
 * visited could delete or rename their passkeys with a form post.
 *
 * This test exists because re-adding the waiver is a five line edit that looks like boilerplate,
 * and nothing else in the estate would notice. phpcs, phpstan and phpunit all see a valid class;
 * the request simply stops being checked.
 *
 * Reflection rather than dispatch, deliberately. The behaviour under test is a declaration, and
 * `BackendValidator` reads that declaration to decide whether to validate at all. Driving a real
 * request would also pass with `admin/security/use_form_key` off, which it is on this install by
 * owner decision, so the dispatch would prove nothing about the code.
 */
class EndpointContractTest extends TestCase
{
    private const NS = 'Nebula\\Passkey\\Controller\\Adminhtml\\';

    /**
     * The control. If waiving CSRF stopped being expressible, or the interface moved, these two
     * would fail and the rest of this class would be asserting the absence of something that can
     * no longer be present anywhere.
     */
    #[DataProvider('loginEndpoints')]
    public function testTheLoginEndpointsWaiveCsrfBecauseThereIsNoSessionYet(string $class): void
    {
        $this->assertTrue(
            is_subclass_of(self::NS . $class, CsrfAwareActionInterface::class),
            $class . ' is reached before login, so it must declare its CSRF exemption explicitly.'
        );
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function loginEndpoints(): array
    {
        return [
            'Auth\\Options' => ['Auth\\Options'],
            'Auth\\Verify' => ['Auth\\Verify'],
        ];
    }

    #[DataProvider('managementEndpoints')]
    public function testTheManagementEndpointsDoNotWaiveCsrf(string $class): void
    {
        $this->assertFalse(
            is_subclass_of(self::NS . $class, CsrfAwareActionInterface::class),
            $class . ' runs under a live admin session, so it must not waive form key validation.'
        );
    }

    /**
     * Ownership of a credential is checked inside each controller; this is the coarser gate in
     * front of it. These implement ActionInterface rather than extending Magento's backend Action,
     * which is what makes them JSON endpoints and is also why nothing applies an ACL to them
     * automatically.
     */
    #[DataProvider('managementEndpoints')]
    public function testTheManagementEndpointsDeclareTheAclResourceTheyCheck(string $class): void
    {
        $fqcn = self::NS . $class;

        $this->assertTrue(
            defined($fqcn . '::ADMIN_RESOURCE'),
            $class . ' must name the ACL resource it checks.'
        );
        $this->assertSame(
            'Nebula_Passkey::passkey_manage',
            constant($fqcn . '::ADMIN_RESOURCE'),
            $class . ' must check the resource etc/acl.xml actually declares.'
        );
    }

    /**
     * The two-step endpoints answer to their own resource, not the passkey one.
     *
     * They are alternatives rather than a hierarchy: a shop may put its administrators on
     * passkeys, or on codes, or on both. Checking `passkey_manage` here would make the second
     * factor unreachable for a role that was deliberately not given passkeys, which is the
     * combination somebody adopting codes INSTEAD of passkeys would hit first.
     */
    #[DataProvider('twoStepEndpoints')]
    public function testTheTwoStepEndpointsAnswerToTheirOwnResource(string $class): void
    {
        $fqcn = self::NS . $class;

        $this->assertTrue(defined($fqcn . '::ADMIN_RESOURCE'), $class . ' must name the ACL resource it checks.');
        $this->assertSame(
            'Nebula_Passkey::two_step_manage',
            constant($fqcn . '::ADMIN_RESOURCE'),
            $class . ' must check the two-step resource rather than the passkey one.'
        );
    }

    /**
     * Every two-step action that WRITES is POST only.
     *
     * A GET that started an enrolment could be triggered by an image tag on any page an
     * administrator visits, and its effect is to replace the authenticator they rely on. Disable is
     * worse: a GET would turn somebody's second factor off from a link. Index is excluded because
     * it writes nothing, and asserting it were POST would be asserting the opposite of what it is.
     *
     * @see AbstractTwoStepAction for why this is a property of the family rather than of each one
     */
    #[DataProvider('twoStepWritingEndpoints')]
    public function testEveryTwoStepWriteIsPostOnly(string $class): void
    {
        $this->assertTrue(
            is_subclass_of(self::NS . $class, HttpPostActionInterface::class),
            $class . ' changes state, so it must refuse GET.'
        );
    }

    /**
     * And they do not waive CSRF either, for the same reason the passkey management endpoints do
     * not: they run under a live admin session.
     */
    #[DataProvider('twoStepEndpoints')]
    public function testTheTwoStepEndpointsDoNotWaiveCsrf(string $class): void
    {
        $this->assertFalse(
            is_subclass_of(self::NS . $class, CsrfAwareActionInterface::class),
            $class . ' runs under a live admin session, so it must not waive form key validation.'
        );
    }

    /**
     * The way back in is not behind a privilege that can be taken away.
     *
     * The obvious resource for these two is `two_step_manage`, the one the enrolment page uses, and
     * it would be a lockout waiting to happen: an administrator enrols, a role change later removes
     * that resource, and the gate then holds them at a challenge they no longer have permission to
     * reach. Nothing in the admin would show it until it happened to somebody.
     *
     * `Magento_Backend::admin` is the resource every administrator has by definition, which is the
     * only correct answer for a page whose entire job is to let a held session continue.
     *
     * @dataProvider does not apply: these two are named rather than provided, because the point is
     * that exactly these two are exempt and nothing else drifts into being.
     */
    #[DataProvider('twoStepRecoveryEndpoints')]
    public function testTheWayBackInIsNotBehindARemovablePrivilege(string $class): void
    {
        $fqcn = self::NS . $class;

        $this->assertTrue(defined($fqcn . '::ADMIN_RESOURCE'), $class . ' must name the ACL resource it checks.');
        $this->assertSame(
            'Magento_Backend::admin',
            constant($fqcn . '::ADMIN_RESOURCE'),
            $class . ' is how a gated administrator gets back in, so it cannot sit behind a '
            . 'privilege a role change can remove.'
        );
    }

    /**
     * And they still validate the form key. They run under a live admin session like the rest.
     */
    #[DataProvider('twoStepRecoveryEndpoints')]
    public function testTheRecoveryEndpointsDoNotWaiveCsrf(string $class): void
    {
        $this->assertFalse(
            is_subclass_of(self::NS . $class, CsrfAwareActionInterface::class),
            $class . ' runs under a live admin session, so it must not waive form key validation.'
        );
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function twoStepRecoveryEndpoints(): array
    {
        return [
            'Totp\\Challenge' => ['Totp\\Challenge'],
            'Totp\\Verify' => ['Totp\\Verify'],
        ];
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function twoStepEndpoints(): array
    {
        return self::twoStepWritingEndpoints() + ['Totp\\Index' => ['Totp\\Index']];
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function twoStepWritingEndpoints(): array
    {
        return [
            'Totp\\Setup' => ['Totp\\Setup'],
            'Totp\\Confirm' => ['Totp\\Confirm'],
            'Totp\\Disable' => ['Totp\\Disable'],
            'Totp\\RegenerateCodes' => ['Totp\\RegenerateCodes'],
        ];
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function managementEndpoints(): array
    {
        return [
            'Passkey\\RegistrationOptions' => ['Passkey\\RegistrationOptions'],
            'Passkey\\RegistrationVerify' => ['Passkey\\RegistrationVerify'],
            'Passkey\\Delete' => ['Passkey\\Delete'],
            'Passkey\\Rename' => ['Passkey\\Rename'],
            'Passkey\\Index' => ['Passkey\\Index'],
        ];
    }

    /**
     * The ACL resource the controllers name has to be the one the module declares, or every check
     * against it answers false and the page is unreachable for everyone but a full administrator,
     * whose `Magento_Backend::all` matches anything.
     */
    public function testTheAclResourceIsDeclaredInAclXml(): void
    {
        $acl = file_get_contents(__DIR__ . '/../../../etc/acl.xml');

        $this->assertIsString($acl);
        $this->assertStringContainsString('Nebula_Passkey::passkey_manage', $acl);
        $this->assertStringContainsString('Nebula_Passkey::two_step_manage', $acl);
    }
}
