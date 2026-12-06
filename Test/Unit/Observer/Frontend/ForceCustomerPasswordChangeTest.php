<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Observer\Frontend;

use Magento\Customer\Model\Customer;
use Magento\Customer\Model\CustomerRegistry;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\ActionFlag;
use Magento\Framework\App\Action\AbstractAction;
use Magento\Framework\App\ActionInterface;
use Magento\Framework\App\Response\RedirectInterface;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Message\Factory as MessageFactory;
use Magento\Framework\Message\ManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Nebula\Theme\Observer\Frontend\ForceCustomerPasswordChange;
use Nebula\Theme\Setup\Patch\Data\AddMustChangePasswordAttribute;

/**
 * The gate, and the four ways it must not fire.
 *
 * The allow list is the whole risk here. Miss the sign-out action and a customer
 * who does not want to comply cannot leave; miss the section-load endpoint and
 * the page furniture breaks while they are trying to.
 */
class ForceCustomerPasswordChangeTest extends TestCase
{
    private CustomerSession&MockObject $session;
    private CustomerRegistry&MockObject $registry;
    private RedirectInterface&MockObject $redirect;
    private ActionFlag&MockObject $actionFlag;
    private ResponseInterface&MockObject $response;
    private ForceCustomerPasswordChange $observer;

    protected function setUp(): void
    {
        $this->session = $this->createMock(CustomerSession::class);
        $this->registry = $this->createMock(CustomerRegistry::class);
        $this->redirect = $this->createMock(RedirectInterface::class);
        $this->actionFlag = $this->createMock(ActionFlag::class);
        $this->response = $this->createMock(ResponseInterface::class);

        $this->observer = new ForceCustomerPasswordChange(
            $this->session,
            $this->registry,
            $this->redirect,
            $this->actionFlag,
            $this->createMock(ManagerInterface::class),
            $this->createMock(MessageFactory::class),
            $this->response
        );
    }

    private function sessionCustomer(bool $mustChange): void
    {
        $customer = $this->createStub(Customer::class);
        $customer->method('getData')->willReturnCallback(
            static fn (string $key): ?int =>
                $key === AddMustChangePasswordAttribute::ATTRIBUTE ? (int) $mustChange : null
        );

        $this->registry->method('retrieve')->with('42')->willReturn($customer);
    }

    private function dispatch(string $fullActionName, ?object $controller = null): void
    {
        $request = new DataObject();
        $request->setData('full_action_name', $fullActionName);

        $event = new Event([
            'request' => new class ($fullActionName) {
                public function __construct(private readonly string $name)
                {
                }

                public function getFullActionName(): string
                {
                    return $this->name;
                }
            },
            'controller_action' => $controller ?? $this->createStub(ActionInterface::class),
        ]);

        $this->observer->execute(new Observer(['event' => $event]));
    }

    public function testAGuestIsNeverRedirected(): void
    {
        $this->session->method('isLoggedIn')->willReturn(false);
        $this->redirect->expects(self::never())->method('redirect');

        $this->dispatch('cms_index_index');
    }

    /**
     * Every one of these has to stay reachable, or the customer is trapped on a
     * page that keeps sending them back to itself.
     *
     * @return array<string, array{0: string}>
     */
    public static function reachableActions(): array
    {
        return [
            'its post' => ['customer_account_editpost'],
            'signing out' => ['customer_account_logout'],
            'the sign-out landing' => ['customer_account_logoutsuccess'],
            'private content' => ['customer_section_load'],
            'the reset-link form' => ['customer_account_createpassword'],
            'the reset-link post' => ['customer_account_createpasswordpost'],
            'the reset-password post' => ['customer_account_resetpasswordpost'],
            'speculation rules' => ['nft_speculation_rules'],
            'passkey management' => ['nebulapasskey_account_passkey_index'],
            'passkey registration options (AJAX)' => ['nebulapasskey_account_passkey_registrationoptions'],
            'passkey registration verify (AJAX)' => ['nebulapasskey_account_passkey_registrationverify'],
            'two-factor setup page' => ['nebulapasskey_account_totp_index'],
            'two-factor setup' => ['nebulapasskey_account_totp_setup'],
            'two-factor confirm (POST)' => ['nebulapasskey_account_totp_confirm'],
            'login-time two-factor challenge' => ['nebulapasskey_totp_challenge'],
            'login-time two-factor verify' => ['nebulapasskey_totp_verify'],
            'passkey enrolment (its own gate target)' => ['nebulapasskey_account_enrolment_index'],
            'passkey enrolment skip' => ['nebulapasskey_account_enrolment_skip'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('reachableActions')]
    public function testTheseActionsStayReachable(string $action): void
    {
        $this->session->method('isLoggedIn')->willReturn(true);
        $this->session->method('getCustomerId')->willReturn(42);
        $this->registry->expects(self::never())->method('retrieve');
        $this->redirect->expects(self::never())->method('redirect');

        $this->dispatch($action);
    }

    public function testACustomerWithoutTheFlagIsLeftAlone(): void
    {
        $observer = new ForceCustomerPasswordChange(
            $this->session,
            $this->registry,
            $this->redirect,
            $this->actionFlag,
            $this->createMock(ManagerInterface::class),
            $this->createMock(MessageFactory::class),
            $this->response
        );

        $this->session->method('isLoggedIn')->willReturn(true);
        $this->session->method('getCustomerId')->willReturn(42);
        $this->sessionCustomer(false);
        $this->redirect->expects(self::never())->method('redirect');

        $event = new Event([
            'request' => new class {
                public function getFullActionName(): string
                {
                    return 'cms_index_index';
                }
            },
            'controller_action' => $controller ?? $this->createStub(ActionInterface::class),
        ]);

        $observer->execute(new Observer(['event' => $event]));
    }

    public function testACustomerMissingFromTheRegistryIsLeftAlone(): void
    {
        $this->session->method('isLoggedIn')->willReturn(true);
        $this->session->method('getCustomerId')->willReturn(42);
        $this->registry->method('retrieve')->with('42')->willThrowException(new NoSuchEntityException());
        $this->redirect->expects(self::never())->method('redirect');

        $this->dispatch('cms_index_index');
    }

    public function testACustomerOnSomebodyElsesPasswordIsSentToChangeIt(): void
    {
        $this->session->method('isLoggedIn')->willReturn(true);
        $this->session->method('getCustomerId')->willReturn(42);
        $this->sessionCustomer(true);

        $this->actionFlag->expects(self::once())->method('set')->with('', 'no-dispatch', '1');
        $this->redirect->expects(self::once())
            ->method('redirect')
            ->with($this->response, 'customer/account/edit', ['changepass' => 1]);

        $this->dispatch('catalog_product_view');
    }

    public function testAFlaggedCustomerOnAnAbstractActionControllerIsRedirected(): void
    {
        $this->session->method('isLoggedIn')->willReturn(true);
        $this->session->method('getCustomerId')->willReturn(42);
        $this->sessionCustomer(true);

        $this->actionFlag->expects(self::once())->method('set')->with('', 'no-dispatch', '1');
        $this->redirect->expects(self::once())
            ->method('redirect')
            ->with($this->response, 'customer/account/edit', ['changepass' => 1]);

        $this->dispatch('catalog_product_view', $this->createStub(AbstractAction::class));
    }

    public function testAFlaggedCustomerOnAPlainActionInterfaceControllerIsRedirected(): void
    {
        $this->session->method('isLoggedIn')->willReturn(true);
        $this->session->method('getCustomerId')->willReturn(42);
        $this->sessionCustomer(true);

        $this->actionFlag->expects(self::once())->method('set')->with('', 'no-dispatch', '1');
        $this->redirect->expects(self::once())
            ->method('redirect')
            ->with($this->response, 'customer/account/edit', ['changepass' => 1]);

        $this->dispatch('company_users_index', new class implements ActionInterface {
            public function execute()
            {
                return null;
            }
        });
    }

    public function testAnUnflaggedCustomerIsNotRedirectedOnEitherControllerKind(): void
    {
        $this->session->method('isLoggedIn')->willReturn(true);
        $this->session->method('getCustomerId')->willReturn(42);
        $this->sessionCustomer(false);

        $this->actionFlag->expects(self::never())->method('set');
        $this->redirect->expects(self::never())->method('redirect');

        $this->dispatch('company_users_index');
        $this->dispatch('catalog_product_view', $this->createStub(AbstractAction::class));
    }

    /**
     * @param array<string, string> $headers
     */
    private function dispatchHttp(string $fullActionName, string $method, array $headers): void
    {
        $request = $this->createMock(\Magento\Framework\App\Request\Http::class);
        $request->method('getFullActionName')->willReturn($fullActionName);
        $request->method('getMethod')->willReturn($method);
        $request->method('getHeader')->willReturnCallback(
            static fn (string $name) => $headers[$name] ?? false
        );

        $event = new Event([
            'request' => $request,
            'controller_action' => $this->createStub(ActionInterface::class),
        ]);

        $this->observer->execute(new Observer(['event' => $event]));
    }

    private function flaggedSession(): void
    {
        $this->session->method('isLoggedIn')->willReturn(true);
        $this->session->method('getCustomerId')->willReturn(42);
        $this->sessionCustomer(true);
    }

    /**
     * @return array<string, array{0: string, 1: array<string, string>}>
     */
    public static function nonPageGets(): array
    {
        return [
            'speculation rules fetch' => ['GET', ['Sec-Fetch-Dest' => 'speculationrules', 'Accept' => 'application/speculationrules+json']],
            'fetch() for JSON' => ['GET', ['Sec-Fetch-Dest' => 'empty', 'Accept' => '*/*']],
            'script' => ['GET', ['Sec-Fetch-Dest' => 'script']],
            'no Sec-Fetch, JSON Accept' => ['GET', ['Accept' => 'application/json']],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('nonPageGets')]
    public function testANonPageGetIsNotRedirected(string $method, array $headers): void
    {
        $this->flaggedSession();
        $this->redirect->expects(self::never())->method('redirect');

        $this->dispatchHttp('some_json_endpoint', $method, $headers);
    }

    /**
     * @return array<string, array{0: string, 1: array<string, string>}>
     */
    public static function gatedRequests(): array
    {
        return [
            'browser navigation' => ['GET', ['Sec-Fetch-Dest' => 'document', 'Accept' => 'text/html,*/*;q=0.8']],
            'iframe' => ['GET', ['Sec-Fetch-Dest' => 'iframe']],
            'old client, HTML Accept' => ['GET', ['Accept' => 'text/html']],
            'no headers at all (curl)' => ['GET', []],
            'AJAX POST' => ['POST', ['Sec-Fetch-Dest' => 'empty', 'Accept' => 'application/json']],
            'form POST' => ['POST', ['Sec-Fetch-Dest' => 'document']],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('gatedRequests')]
    public function testPagesAndEveryPostAreStillGated(string $method, array $headers): void
    {
        $this->flaggedSession();
        $this->redirect->expects(self::once())->method('redirect');

        $this->dispatchHttp('checkout_cart_add', $method, $headers);
    }

    /**
     * @return array{0: ForceCustomerPasswordChange, 1: ManagerInterface&MockObject, 2: MessageFactory&MockObject}
     */
    private function observerWithMessages(): array
    {
        $messages = $this->createMock(ManagerInterface::class);
        $factory = $this->createMock(MessageFactory::class);
        $factory->method('create')->willReturnCallback(
            fn (string $type, string $text) => $this->createConfiguredStub(
                \Magento\Framework\Message\MessageInterface::class,
                ['getType' => $type, 'getText' => $text]
            )
        );

        return [
            new ForceCustomerPasswordChange(
                $this->session,
                $this->registry,
                $this->redirect,
                $this->actionFlag,
                $messages,
                $factory,
                $this->response
            ),
            $messages,
            $factory,
        ];
    }

    public function testTheEditFormTellsAFlaggedCustomerTheyWillBeLoggedOut(): void
    {
        [$this->observer, $messages, $factory] = $this->observerWithMessages();
        $this->session->method('isLoggedIn')->willReturn(true);
        $this->session->method('getCustomerId')->willReturn(42);
        $this->sessionCustomer(true);
        $this->redirect->expects(self::never())->method('redirect');
        $this->actionFlag->expects(self::never())->method('set');
        $factory->expects(self::once())->method('create')->with(
            'notice',
            self::logicalAnd(
                self::stringContains('choose your own'),
                self::stringContains('you will be logged out')
            )
        );
        $messages->expects(self::once())->method('addUniqueMessages');

        $this->dispatch('customer_account_edit');
    }

    public function testTheEditFormSaysNothingToAnUnflaggedCustomer(): void
    {
        [$this->observer, $messages] = $this->observerWithMessages();
        $this->session->method('isLoggedIn')->willReturn(true);
        $this->session->method('getCustomerId')->willReturn(42);
        $this->sessionCustomer(false);
        $this->redirect->expects(self::never())->method('redirect');
        $messages->expects(self::never())->method('addUniqueMessages');

        $this->dispatch('customer_account_edit');
    }

    public function testTheRedirectNoticeAlsoWarnsAboutTheLogout(): void
    {
        [$this->observer, $messages, $factory] = $this->observerWithMessages();
        $this->session->method('isLoggedIn')->willReturn(true);
        $this->session->method('getCustomerId')->willReturn(42);
        $this->sessionCustomer(true);
        $this->redirect->expects(self::once())->method('redirect');
        $factory->expects(self::once())->method('create')
            ->with('notice', self::stringContains('you will be logged out'));
        $messages->expects(self::once())->method('addUniqueMessages');

        $this->dispatch('cms_index_index');
    }
}
