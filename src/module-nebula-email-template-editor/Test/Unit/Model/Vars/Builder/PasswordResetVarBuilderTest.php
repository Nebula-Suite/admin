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
use Nebula\EmailTemplateEditor\Model\Vars\Builder\PasswordResetVarBuilder;

class PasswordResetVarBuilderTest extends TestCase
{
    private CustomerRepositoryInterface&MockObject $customerRepository;
    private CustomerViewHelper&MockObject $customerViewHelper;
    private StoreManagerInterface&MockObject $storeManager;
    private LoggerInterface&MockObject $logger;
    private PasswordResetVarBuilder $builder;

    protected function setUp(): void
    {
        $this->customerRepository = $this->createMock(CustomerRepositoryInterface::class);
        $this->customerViewHelper = $this->createMock(CustomerViewHelper::class);
        $this->storeManager = $this->createMock(StoreManagerInterface::class);
        $this->logger = $this->createMock(LoggerInterface::class);

        $this->builder = new PasswordResetVarBuilder(
            $this->customerRepository,
            $this->customerViewHelper,
            $this->storeManager,
            $this->logger
        );
    }

    /**
     * The security guarantee: a preview must NEVER carry a customer's live reset token.
     * The builder emits a fixed, non-functional placeholder regardless of the customer.
     */
    public function testBuildNeverExposesARealResetToken(): void
    {
        $customer = $this->createMock(CustomerInterface::class);
        $customer->method('getId')->willReturn(5);
        $customer->method('getEmail')->willReturn('jane@example.com');
        $customer->method('getFirstname')->willReturn('Jane');
        $customer->method('getLastname')->willReturn('Doe');

        $this->customerRepository->expects(self::once())->method('getById')->with(5)->willReturn($customer);
        $this->customerViewHelper->method('getCustomerName')->willReturn('Jane Doe');
        $this->storeManager->method('getStore')->willReturn(null);

        $result = $this->builder->build('5', 1);

        self::assertArrayHasKey('customer', $result);
        $token = $result['customer']->getData('rp_token');
        self::assertSame('preview-token-not-a-real-reset-token', $token);
        // A real Magento reset token is a 64-char hash — the placeholder must not look like one.
        self::assertLessThan(64, strlen((string) $token));
        // Non-secret customer fields still pass through for a useful preview.
        self::assertSame('jane@example.com', $result['customer']->getData('email'));
        self::assertSame('Jane Doe', $result['customer']->getData('name'));
    }

    public function testBuildReturnsEmptyArrayAndLogsWhenCustomerCannotBeLoaded(): void
    {
        $this->customerRepository->method('getById')
            ->willThrowException(new \RuntimeException('No such entity.'));
        $this->logger->expects(self::once())->method('notice');

        self::assertSame([], $this->builder->build('999', 1));
    }
}
