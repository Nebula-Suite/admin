<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Controller\Adminhtml\CustomerLoginAs;

use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Nebula\Theme\Controller\Adminhtml\CustomerLoginAs\End;
use Nebula\Theme\Model\Customer\LoginAsCustomerState;

/**
 * Ending the customer session an administrator has open.
 */
class EndTest extends TestCase
{
    private LoginAsCustomerState&MockObject $state;
    private End $controller;

    /** @var array<string, mixed> */
    private array $response = [];

    protected function setUp(): void
    {
        $json = $this->createMock(Json::class);
        $json->method('setData')->willReturnCallback(function (array $data) use ($json): Json {
            $this->response = $data;
            return $json;
        });
        $jsonFactory = $this->createMock(JsonFactory::class);
        $jsonFactory->method('create')->willReturn($json);

        $context = $this->createMock(Context::class);
        $context->method('getRequest')->willReturn($this->createMock(HttpRequest::class));

        $this->state = $this->createMock(LoginAsCustomerState::class);

        $this->controller = new End($context, $this->state, $jsonFactory);
    }

    /**
     * Deliberately the same permission as starting one. Nobody who could open a
     * session should be prevented from closing it.
     */
    public function testEndingASessionIsTheSamePermissionAsStartingOne(): void
    {
        self::assertSame('Magento_LoginAsCustomer::login', End::ADMIN_RESOURCE);
    }

    public function testAcceptsOnlyAPost(): void
    {
        self::assertInstanceOf(HttpPostActionInterface::class, $this->controller);
    }

    public function testReportsTheSessionEnded(): void
    {
        $this->state->expects($this->once())->method('endSession')->willReturn(true);

        $this->controller->execute();

        self::assertTrue($this->response['success']);
    }

    /**
     * Saying it ended when it did not is the one answer that matters here: the
     * row would stop offering to end a session that is still live.
     */
    public function testReportsAFailureRatherThanClaimingSuccess(): void
    {
        $this->state->method('endSession')->willReturn(false);

        $this->controller->execute();

        self::assertFalse($this->response['success']);
    }
}
