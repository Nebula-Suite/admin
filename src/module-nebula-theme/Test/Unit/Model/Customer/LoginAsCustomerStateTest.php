<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Customer;

use Magento\Backend\Model\Auth\Session as AdminSession;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Model\Config\Share;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\ObjectManagerInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\User\Model\User;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\Theme\Model\Customer\LoginAsCustomerState;

/**
 * The state the Password & Security panel draws Login as Customer from.
 *
 * The point of this class is that the answer is known BEFORE the admin clicks.
 * Core's is known only after: the gate runs inside the controller and its
 * refusal comes back as JSON. So the cases below are the six ways the answer
 * can be no, plus the one way it is yes, and each asserts what the row would
 * say rather than that some boolean was returned.
 *
 * Every stand-in for a Login as Customer interface is an anonymous class rather
 * than a mock. Those interfaces belong to optional modules that are not in the
 * narrow Magento set CI installs, and a test that only runs where they happen
 * to be present is a test nobody runs. Same reasoning as
 * {@see \Nebula\Passkey\Test\Unit\Model\TwoFactor\AdminTwoFactorBridgeTest}.
 */
class LoginAsCustomerStateTest extends TestCase
{
    /*
     * Written as strings, not `::class`. They are lookup keys here, and naming
     * the types would enrol two optional modules in the narrow Magento set CI
     * installs — `nebula-gates test-deps` reads every `Magento\…` a unit test
     * mentions as a package the suite needs on the autoloader.
     */
    private const GATE = 'Magento\\LoginAsCustomerApi\\Api\\IsLoginAsCustomerEnabledForCustomerInterface';
    private const SESSION = 'Magento\\LoginAsCustomerApi\\Api\\IsLoginAsCustomerSessionActiveInterface';
    private const ASSISTANCE = 'Magento\\LoginAsCustomerAssistance\\Api\\IsAssistanceEnabledInterface';
    private const SET_ASSISTANCE = 'Magento\\LoginAsCustomerAssistance\\Api\\SetAssistanceInterface';

    /**
     * The control. Without it a state object that answered no to everything
     * would satisfy every refusal below.
     */
    public function testTheRowIsDrawnAndOfferedWhenEverythingSaysYes(): void
    {
        $status = $this->state()->forCustomer(1);

        $this->assertTrue($status->isVisible());
        $this->assertTrue($status->allowed);
        $this->assertSame('', $status->getReason());
        $this->assertTrue($status->assistanceAllowed);
    }

    /**
     * A store that does not run Login as Customer at all. Nothing is drawn, and
     * nothing is looked up — the lookup is what would fatal, because the DI
     * preferences behind these interfaces only exist while the modules do.
     */
    public function testNothingIsDrawnOrLookedUpWhenTheModulesAreAbsent(): void
    {
        $objectManager = $this->createMock(ObjectManagerInterface::class);
        $objectManager->expects($this->never())->method('get');

        $status = $this->state(moduleEnabled: false, objectManager: $objectManager)->forCustomer(1);

        $this->assertFalse($status->isVisible());
        $this->assertFalse($status->moduleAvailable);
    }

    /**
     * The merchant's switch. Both rows disappear rather than erroring, which is
     * the third proof in the plan's phase 3.
     */
    public function testNothingIsDrawnWhenTheMerchantHasTurnedTheFeatureOff(): void
    {
        $status = $this->state(featureEnabled: false)->forCustomer(1);

        $this->assertFalse($status->isVisible());
        $this->assertTrue($status->moduleAvailable);
    }

    /**
     * A role without `Magento_LoginAsCustomer::login` sees no row at all. Not a
     * disabled one: a disabled control still advertises a capability, and this
     * role can never have it.
     */
    public function testNoRowIsDrawnForARoleThatCouldNotUseIt(): void
    {
        $status = $this->state(mayLogin: false)->forCustomer(1);

        $this->assertFalse($status->isVisible());
        $this->assertTrue($status->featureEnabled);
    }

    /**
     * The case core handles worst, and the main reason to build this. The row
     * is visible, disabled, and already carries the reason — beside the toggle
     * that changes it.
     */
    public function testTheRowStatesWhyWhenTheCustomerHasNotAllowedAssistance(): void
    {
        $status = $this->state(
            gateMessages: ['Login as Customer assistance is disabled for this Customer.'],
            assistanceAllowed: false
        )->forCustomer(1);

        $this->assertTrue($status->isVisible());
        $this->assertFalse($status->allowed);
        $this->assertFalse($status->assistanceAllowed);
        $this->assertStringContainsString('assistance', $status->getReason());
    }

    /**
     * Offering a second session when one is already open is the offer core
     * makes, and it is the one thing the admin screen never says out loud.
     */
    public function testAnOpenSessionIsReported(): void
    {
        $status = $this->state(sessionActive: true)->forCustomer(1);

        $this->assertTrue($status->sessionActive);
    }

    /**
     * One candidate is a question with one answer, so it is not asked, even
     * with the manual-choice flag on.
     */
    public function testNoStoreViewIsAskedForWhenOnlyOneCanBeChosen(): void
    {
        $status = $this->state(manualStoreChoice: true, storeViews: [[1, 'Default Store View', 1]])
            ->forCustomer(1);

        $this->assertFalse($status->needsStoreChoice);
        $this->assertCount(1, $status->storeViews);
    }

    /**
     * @return void
     */
    public function testAStoreViewIsAskedForWhenThereIsAChoiceAndCoreWillAcceptOne(): void
    {
        $status = $this->state(
            manualStoreChoice: true,
            storeViews: [[1, 'Default Store View', 1], [2, 'French', 1]]
        )->forCustomer(1);

        $this->assertTrue($status->needsStoreChoice);
        $this->assertSame(
            [['value' => 1, 'label' => 'Default Store View'], ['value' => 2, 'label' => 'French']],
            $status->storeViews
        );
    }

    /**
     * Core ignores `store_id` entirely unless the manual-choice flag is on, so
     * offering the picker anyway would be a control that changes nothing.
     */
    public function testNoStoreViewIsAskedForWhenCoreWouldIgnoreTheAnswer(): void
    {
        $status = $this->state(
            manualStoreChoice: false,
            storeViews: [[1, 'Default Store View', 1], [2, 'French', 1]]
        )->forCustomer(1);

        $this->assertFalse($status->needsStoreChoice);
    }

    /**
     * A customer on one website is not offered a store view on another, unless
     * customer accounts are shared globally — in which case core signs them in
     * to the default store view and every view is reachable.
     */
    public function testOnlyTheCustomersOwnWebsitesStoreViewsAreOffered(): void
    {
        $status = $this->state(
            globalAccountScope: false,
            customerWebsiteId: 2,
            manualStoreChoice: true,
            storeViews: [[1, 'Default Store View', 1], [2, 'Second Website View', 2], [3, 'Also Second', 2]]
        )->forCustomer(1);

        $this->assertSame(
            [['value' => 2, 'label' => 'Second Website View'], ['value' => 3, 'label' => 'Also Second']],
            $status->storeViews
        );
    }

    /**
     * A gate that cannot be read refuses, and says nothing more specific than
     * that. Reporting "allowed" from a failed read would draw an enabled row
     * over a controller that is about to refuse it.
     */
    public function testAnUnreadableGateRefusesAndIsLogged(): void
    {
        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $objectManager->method('get')->willThrowException(new \RuntimeException('no such preference'));

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->atLeastOnce())->method('warning');

        $status = $this->state(objectManager: $objectManager, logger: $logger)->forCustomer(1);

        $this->assertTrue($status->isVisible());
        $this->assertFalse($status->allowed);
        $this->assertNotSame('', $status->getReason());
    }

    /**
     * Consent is written through core's own writer, so the storefront opt-in
     * and this one land in the same place.
     */
    public function testConsentIsWrittenThroughCoresOwnWriter(): void
    {
        $writer = $this->setAssistance();

        $this->state(setAssistance: $writer)->setAssistanceAllowed(7, true);

        $this->assertSame([7, true], $writer->written);
    }

    /**
     * @return void
     */
    public function testNoConsentIsWrittenWhenTheAssistanceModuleIsAbsent(): void
    {
        $writer = $this->setAssistance();

        $this->state(moduleEnabled: false, setAssistance: $writer)->setAssistanceAllowed(7, true);

        $this->assertSame([], $writer->written);
    }

    /**
     * @param bool $moduleEnabled
     * @param bool $featureEnabled
     * @param bool $mayLogin
     * @param bool $manualStoreChoice
     * @param string[] $gateMessages
     * @param bool $assistanceAllowed
     * @param bool $sessionActive
     * @param array<int, array{0: int, 1: string, 2: int}> $storeViews
     * @param bool $globalAccountScope
     * @param int $customerWebsiteId
     * @param \Magento\Framework\ObjectManagerInterface|null $objectManager
     * @param \Psr\Log\LoggerInterface|null $logger
     * @param object|null $setAssistance
     * @return \Nebula\Theme\Model\Customer\LoginAsCustomerState
     */
    private function state(
        bool $moduleEnabled = true,
        bool $featureEnabled = true,
        bool $mayLogin = true,
        bool $manualStoreChoice = false,
        array $gateMessages = [],
        bool $assistanceAllowed = true,
        bool $sessionActive = false,
        array $storeViews = [[1, 'Default Store View', 1]],
        bool $globalAccountScope = true,
        int $customerWebsiteId = 1,
        ?ObjectManagerInterface $objectManager = null,
        ?LoggerInterface $logger = null,
        ?object $setAssistance = null
    ): LoginAsCustomerState {
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn($mayLogin);

        $moduleManager = $this->createStub(ModuleManager::class);
        $moduleManager->method('isEnabled')->willReturn($moduleEnabled);

        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('isSetFlag')->willReturnCallback(
            static fn (string $path): bool => str_contains($path, 'manual_choice')
                ? $manualStoreChoice
                : $featureEnabled
        );

        $share = $this->createStub(Share::class);
        $share->method('isGlobalScope')->willReturn($globalAccountScope);

        return new LoginAsCustomerState(
            $authorization,
            $moduleManager,
            $scopeConfig,
            $objectManager ?? $this->objectManager(
                $gateMessages,
                $assistanceAllowed,
                $sessionActive,
                $setAssistance ?? $this->setAssistance()
            ),
            $this->adminSession(),
            $this->customerRepository($customerWebsiteId),
            $share,
            $this->storeManager($storeViews),
            $logger ?? $this->createStub(LoggerInterface::class)
        );
    }

    /**
     * @param string[] $gateMessages
     * @param bool $assistanceAllowed
     * @param bool $sessionActive
     * @param object $setAssistance
     * @return \Magento\Framework\ObjectManagerInterface
     */
    private function objectManager(
        array $gateMessages,
        bool $assistanceAllowed,
        bool $sessionActive,
        object $setAssistance
    ): ObjectManagerInterface {
        $gate = new class ($gateMessages) {
            /** @param string[] $messages */
            public function __construct(private readonly array $messages)
            {
            }

            public function execute(int $customerId): object
            {
                return new class ($this->messages) {
                    /** @param string[] $messages */
                    public function __construct(private readonly array $messages)
                    {
                    }

                    public function isEnabled(): bool
                    {
                        return $this->messages === [];
                    }

                    /** @return string[] */
                    public function getMessages(): array
                    {
                        return $this->messages;
                    }
                };
            }
        };

        $assistance = new class ($assistanceAllowed) {
            public function __construct(private readonly bool $allowed)
            {
            }

            public function execute(int $customerId): bool
            {
                return $this->allowed;
            }
        };

        $session = new class ($sessionActive) {
            public function __construct(private readonly bool $active)
            {
            }

            public function execute(int $customerId, int $adminId): bool
            {
                return $this->active;
            }
        };

        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $objectManager->method('get')->willReturnCallback(
            static fn (string $type): object => match ($type) {
                self::GATE => $gate,
                self::ASSISTANCE => $assistance,
                self::SESSION => $session,
                self::SET_ASSISTANCE => $setAssistance,
                default => throw new \RuntimeException('unexpected lookup: ' . $type),
            }
        );

        return $objectManager;
    }

    /**
     * Records rather than asserts, so that the state object's own catch-all
     * cannot swallow a failed assertion and turn it into the refusal the test
     * was about to expect.
     *
     * @return object
     */
    private function setAssistance(): object
    {
        return new class {
            /** @var array<int, mixed> */
            public array $written = [];

            public function execute(int $customerId, bool $isEnabled): void
            {
                $this->written = [$customerId, $isEnabled];
            }
        };
    }

    /**
     * @return \Magento\Backend\Model\Auth\Session
     */
    private function adminSession(): AdminSession
    {
        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn(4);

        // getUser is DataObject magic rather than a declared method, so it only
        // exists through __call and cannot be configured by name. Configuring it
        // by name fails with a message about the method not existing, which
        // reads like the class under test is calling something imaginary.
        $session = $this->createStub(AdminSession::class);
        $session->method('__call')->willReturnCallback(
            static fn (string $method): ?User => $method === 'getUser' ? $user : null
        );

        return $session;
    }

    /**
     * @param int $websiteId
     * @return \Magento\Customer\Api\CustomerRepositoryInterface
     */
    private function customerRepository(int $websiteId): CustomerRepositoryInterface
    {
        $customer = $this->createStub(CustomerInterface::class);
        $customer->method('getWebsiteId')->willReturn($websiteId);

        $repository = $this->createStub(CustomerRepositoryInterface::class);
        $repository->method('getById')->willReturn($customer);

        return $repository;
    }

    /**
     * @param array<int, array{0: int, 1: string, 2: int}> $storeViews
     * @return \Magento\Store\Model\StoreManagerInterface
     */
    private function storeManager(array $storeViews): StoreManagerInterface
    {
        $stores = array_map(
            static fn (array $row): object => new class ($row[0], $row[1], $row[2]) {
                public function __construct(
                    private readonly int $id,
                    private readonly string $name,
                    private readonly int $websiteId
                ) {
                }

                public function getId(): int
                {
                    return $this->id;
                }

                public function getName(): string
                {
                    return $this->name;
                }

                public function getWebsiteId(): int
                {
                    return $this->websiteId;
                }
            },
            $storeViews
        );

        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStores')->willReturn($stores);

        return $storeManager;
    }
}
