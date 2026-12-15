<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Controller\Adminhtml\CustomerAssistance;

use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\Theme\Controller\Adminhtml\CustomerAssistance\Set;
use Nebula\Theme\Model\Customer\LoginAsCustomerState;
use Nebula\Theme\Model\Customer\LoginAsCustomerStatus;

/**
 * Recording a customer's consent to remote shopping assistance.
 *
 * The behaviour worth pinning is that the answer is a re-read rather than an
 * echo. A screen that re-enabled its Login as Customer row because one write
 * succeeded would be offering an action core's controller is about to refuse
 * for a reason this write never touched.
 */
class SetTest extends TestCase
{
    private HttpRequest&MockObject $request;
    private LoginAsCustomerState&MockObject $state;
    private Set $controller;

    /** @var array<string, mixed> */
    private array $response = [];

    /** @var array<string, mixed> */
    private array $params = [];

    protected function setUp(): void
    {
        $this->params = ['customer_id' => 42, 'allowed' => '1'];

        $this->request = $this->createMock(HttpRequest::class);
        $this->request->method('getParam')->willReturnCallback(
            fn (string $name) => $this->params[$name] ?? null
        );

        $json = $this->createMock(Json::class);
        $json->method('setData')->willReturnCallback(function (array $data) use ($json): Json {
            $this->response = $data;
            return $json;
        });
        $jsonFactory = $this->createMock(JsonFactory::class);
        $jsonFactory->method('create')->willReturn($json);

        $context = $this->createMock(Context::class);
        $context->method('getRequest')->willReturn($this->request);

        $this->state = $this->createMock(LoginAsCustomerState::class);

        $this->controller = new Set(
            $context,
            $this->state,
            $jsonFactory,
            $this->createMock(LoggerInterface::class)
        );
    }

    /**
     * Consent has its own core permission precisely so it can be granted
     * separately from editing a customer, and a control that rode inside the
     * customer save could not honour that.
     */
    public function testIsGuardedByCoresOwnConsentPermission(): void
    {
        self::assertSame('Magento_LoginAsCustomer::allow_shopping_assistance', Set::ADMIN_RESOURCE);
        self::assertNotSame('Magento_Customer::manage', Set::ADMIN_RESOURCE);
    }

    public function testAcceptsOnlyAPost(): void
    {
        self::assertInstanceOf(HttpPostActionInterface::class, $this->controller);
    }

    public function testWritesTheConsentAndAnswersWithTheReReadGate(): void
    {
        $this->state->expects($this->once())->method('setAssistanceAllowed')->with(42, true);
        $this->state->method('forCustomer')->willReturn(
            new LoginAsCustomerStatus(
                moduleAvailable: true,
                featureEnabled: true,
                mayLogin: true,
                allowed: true,
                assistanceSupported: true,
                assistanceAllowed: true
            )
        );

        $this->controller->execute();

        self::assertTrue($this->response['success']);
        self::assertTrue($this->response['assistanceAllowed']);
        self::assertTrue($this->response['allowed']);
        self::assertSame('', $this->response['reason']);
    }

    /**
     * The case the re-read exists for. Consent is given, and the gate still
     * says no for a reason that has nothing to do with it — here a resolver
     * some other module contributed to core's chain.
     */
    public function testTheRowStaysRefusedWhenSomethingElseInTheChainRefuses(): void
    {
        $this->state->method('forCustomer')->willReturn(
            new LoginAsCustomerStatus(
                moduleAvailable: true,
                featureEnabled: true,
                mayLogin: true,
                allowed: false,
                messages: ['This customer is under review.'],
                assistanceSupported: true,
                assistanceAllowed: true
            )
        );

        $this->controller->execute();

        self::assertTrue($this->response['success']);
        self::assertTrue($this->response['assistanceAllowed']);
        self::assertFalse($this->response['allowed']);
        self::assertSame('This customer is under review.', $this->response['reason']);
    }

    public function testWritesNothingWithoutACustomer(): void
    {
        $this->params['customer_id'] = 0;
        $this->state->expects($this->never())->method('setAssistanceAllowed');

        $this->controller->execute();

        self::assertFalse($this->response['success']);
    }

    /**
     * A failed write is reported as a failure rather than thrown, so the screen
     * keeps showing the state the server still holds instead of an error page
     * over a customer form with unsaved edits in it.
     */
    public function testAFailedWriteIsReportedRatherThanThrown(): void
    {
        $this->state->method('setAssistanceAllowed')
            ->willThrowException(new \RuntimeException('the table is gone'));

        $this->controller->execute();

        self::assertFalse($this->response['success']);
        self::assertArrayNotHasKey('allowed', $this->response);
    }
}
