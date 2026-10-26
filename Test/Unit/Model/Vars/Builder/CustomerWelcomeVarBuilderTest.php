<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Test\Unit\Model\Vars\Builder;

use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Helper\View as CustomerViewHelper;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\EmailTemplateEditor\Model\Vars\Builder\CustomerWelcomeVarBuilder;

class CustomerWelcomeVarBuilderTest extends TestCase
{
    private CustomerRepositoryInterface&MockObject $customerRepository;
    private CustomerViewHelper&MockObject $customerViewHelper;
    private StoreManagerInterface&MockObject $storeManager;
    private LoggerInterface&MockObject $logger;
    private CustomerWelcomeVarBuilder $builder;

    protected function setUp(): void
    {
        $this->customerRepository = $this->createMock(CustomerRepositoryInterface::class);
        $this->customerViewHelper = $this->createMock(CustomerViewHelper::class);
        $this->storeManager = $this->createMock(StoreManagerInterface::class);
        $this->logger = $this->createMock(LoggerInterface::class);

        $this->builder = new CustomerWelcomeVarBuilder(
            $this->customerRepository,
            $this->customerViewHelper,
            $this->storeManager,
            $this->logger
        );
    }

    /**
     * The security guarantee: a welcome/confirmation preview must NEVER carry the
     * customer's real account-confirmation key (a live "confirm account" credential).
     */
    public function testBuildNeverExposesTheRealConfirmationKey(): void
    {
        $customer = $this->createMock(CustomerInterface::class);
        $customer->method('getId')->willReturn(9);
        $customer->method('getEmail')->willReturn('joe@example.com');
        // A real confirmation key would be a random hash — the builder must not use it.
        $customer->method('getConfirmation')->willReturn('REAL-SECRET-CONFIRMATION-abc123');

        $this->customerRepository->method('getById')->with(9)->willReturn($customer);
        $this->customerViewHelper->method('getCustomerName')->willReturn('Joe Bloggs');
        $this->storeManager->method('getStore')->willReturn(null);

        $result = $this->builder->build('9', 1);

        $confirmation = $result['customer']->getData('confirmation');
        self::assertSame('preview-confirmation-not-a-real-key', $confirmation);
        self::assertStringNotContainsString('REAL-SECRET', (string) $confirmation);
        self::assertSame('joe@example.com', $result['customer']->getData('email'));
    }

    public function testBuildReturnsEmptyArrayAndLogsWhenCustomerCannotBeLoaded(): void
    {
        $this->customerRepository->method('getById')
            ->willThrowException(new \RuntimeException('No such entity.'));
        $this->logger->expects(self::once())->method('notice');

        self::assertSame([], $this->builder->build('404', 1));
    }
}
