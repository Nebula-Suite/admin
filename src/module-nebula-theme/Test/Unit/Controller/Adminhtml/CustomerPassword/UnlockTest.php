<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Controller\Adminhtml\CustomerPassword;

use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\Theme\Controller\Adminhtml\CustomerPassword\Unlock;
use Nebula\Theme\Model\Customer\AccountUnlocker;

/**
 * The standalone unlock controller: it unlocks the customer it was given, refuses
 * without one, and never lets a failure read as a success.
 */
class UnlockTest extends TestCase
{
    private HttpRequest&MockObject $request;
    private AccountUnlocker&MockObject $unlocker;
    private Unlock $controller;

    /** @var array<string, mixed> */
    private array $response = [];

    /** @var array<string, mixed> */
    private array $params = [];

    protected function setUp(): void
    {
        $this->params = ['customer_id' => 42];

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

        $this->unlocker = $this->createMock(AccountUnlocker::class);

        $this->controller = new Unlock(
            $context,
            $this->unlocker,
            $jsonFactory,
            $this->createMock(LoggerInterface::class)
        );
    }

    public function testItUnlocksTheCustomerAndReportsSuccess(): void
    {
        $this->unlocker->expects($this->once())->method('unlock')->with(42);

        $this->controller->execute();

        $this->assertTrue($this->response['success']);
    }

    public function testItRefusesWithoutACustomerAndNeverTouchesTheUnlocker(): void
    {
        $this->params['customer_id'] = 0;
        $this->unlocker->expects($this->never())->method('unlock');

        $this->controller->execute();

        $this->assertFalse($this->response['success']);
    }

    public function testANonScalarCustomerIdIsRefusedRatherThanCastToOne(): void
    {
        // customer_id[]=x arrives as an array; a bare (int) cast would yield 1 and unlock the
        // wrong account. The guard treats it as no customer.
        $this->params['customer_id'] = ['x'];
        $this->unlocker->expects($this->never())->method('unlock');

        $this->controller->execute();

        $this->assertFalse($this->response['success']);
    }

    public function testAFailureIsReportedAsFailureNotSuccess(): void
    {
        $this->unlocker->method('unlock')->willThrowException(new \RuntimeException('registry blew up'));

        $this->controller->execute();

        $this->assertFalse($this->response['success']);
        // The refusal says nothing about the internals.
        $this->assertStringNotContainsStringIgnoringCase('registry', (string) $this->response['message']);
    }
}
