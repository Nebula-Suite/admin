<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Observer\Frontend;

use Magento\Customer\Model\Customer;
use Magento\Customer\Model\CustomerRegistry;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\ActionFlag;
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
    private ForceCustomerPasswordChange $observer;

    protected function setUp(): void
    {
        $this->session = $this->createMock(CustomerSession::class);
        $this->registry = $this->createMock(CustomerRegistry::class);
        $this->redirect = $this->createMock(RedirectInterface::class);
        $this->actionFlag = $this->createMock(ActionFlag::class);

        $this->observer = new ForceCustomerPasswordChange(
            $this->session,
            $this->registry,
            $this->redirect,
            $this->actionFlag,
            $this->createMock(ManagerInterface::class),
            $this->createMock(MessageFactory::class)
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

    private function dispatch(string $fullActionName): void
    {
        $request = new DataObject();
        $request->setData('full_action_name', $fullActionName);

        $controller = $this->createStub(\Magento\Framework\App\ActionInterface::class);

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
            'controller_action' => new class ($this->createStub(ResponseInterface::class)) {
                public function __construct(private readonly ResponseInterface $response)
                {
                }

                public function getResponse(): ResponseInterface
                {
                    return $this->response;
                }
            },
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
            'the edit form itself' => ['customer_account_edit'],
            'its post' => ['customer_account_editpost'],
            'signing out' => ['customer_account_logout'],
            'the sign-out landing' => ['customer_account_logoutsuccess'],
            'private content' => ['customer_section_load'],
            'the reset-link form' => ['customer_account_createpassword'],
            'the reset-link post' => ['customer_account_createpasswordpost'],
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
            $this->createMock(MessageFactory::class)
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
            'controller_action' => new class ($this->createStub(ResponseInterface::class)) {
                public function __construct(private readonly ResponseInterface $response)
                {
                }

                public function getResponse(): ResponseInterface
                {
                    return $this->response;
                }
            },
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
            ->with(self::anything(), 'customer/account/edit', ['changepass' => 1]);

        $this->dispatch('catalog_product_view');
    }
}
