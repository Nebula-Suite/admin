<?php

declare(strict_types=1);

namespace Nebula\User\Test\Unit\Model\DataProvider;

use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\State;
use Magento\Framework\DataObject;
use Nebula\Component\Model\Diagnostics\InertNoticePreference;
use PHPUnit\Framework\TestCase;
use Nebula\User\Model\DataProvider\AccountProvider;

/**
 * Account Setting: the signed-in administrator editing their own record.
 *
 * The subject comes from the auth session, never from a param, so the test that
 * matters is the negative one: no id anywhere in the request may change whose
 * account is loaded. The other is the password allowlist — this form posts back
 * to a controller that applies what it is given, and a pre-filled
 * `current_password` would defeat the identity check guarding it.
 */
class AccountProviderTest extends TestCase
{
    /**
     * `Session::getUser()` exists only as an `@method` annotation, so it cannot
     * be stubbed — it is magic, and PHPUnit refuses to configure a method the
     * class does not declare. Subclassing with a constructor that skips the
     * parent's is the way in; nothing else on the session is touched.
     *
     * @param array<string, mixed>|null $data
     */
    private function provider(?array $data): AccountProvider
    {
        $user = $data === null ? null : new class ($data) extends DataObject {
            public function getId(): mixed
            {
                return $this->_getData('user_id');
            }
        };

        $session = new class ($user) extends Session {
            public function __construct(private ?DataObject $user)
            {
            }

            public function getUser(): ?DataObject
            {
                return $this->user;
            }
        };

        $state = $this->createStub(State::class);
        $state->method('getMode')->willReturn(State::MODE_DEVELOPER);

        return new AccountProvider($session, new InertNoticePreference($session, $state));
    }

    /** @return array<string, mixed> */
    private function fullUser(): array
    {
        return [
            'user_id' => 1,
            'username' => 'ada',
            'firstname' => 'Ada',
            'lastname' => 'Lovelace',
            'email' => 'ada@example.com',
            'interface_locale' => 'en_GB',
            'password' => '$2y$hash',
            'rp_token' => 'reset-token',
        ];
    }

    public function testTheSignedInUsersOwnRecordIsReturned(): void
    {
        $data = $this->provider($this->fullUser())->getData([]);

        $this->assertSame('1', $data['user_id']);
        $this->assertSame('ada', $data['username']);
        $this->assertSame('Ada', $data['firstname']);
        $this->assertSame('Lovelace', $data['lastname']);
        $this->assertSame('ada@example.com', $data['email']);
        $this->assertSame('en_GB', $data['interface_locale']);
    }

    /**
     * `current_password` is the identity check the save controller demands, and
     * `password` is the new one. Either arriving pre-filled turns a form the
     * admin only opened into one that can be submitted as-is.
     */
    public function testNoPasswordFieldIsEverPopulated(): void
    {
        $data = $this->provider($this->fullUser())->getData([]);

        $this->assertSame(
            ['user_id', 'username', 'firstname', 'lastname', 'email', 'interface_locale', 'nebula_inert_notice'],
            array_keys($data),
            'the returned keys are an allowlist; password, current_password and rp_token must stay out'
        );
    }

    /**
     * The whole point of reading from the session: params are attacker-supplied
     * and must not select the record.
     */
    public function testAnIdInTheParamsCannotRedirectTheLoad(): void
    {
        $data = $this->provider($this->fullUser())->getData([], ['entityId' => 999, 'user_id' => 999]);

        $this->assertSame('1', $data['user_id']);
    }

    public function testNoSessionUserYieldsNothingRatherThanABlankAccountForm(): void
    {
        $this->assertSame([], $this->provider(null)->getData([]));
    }
}
