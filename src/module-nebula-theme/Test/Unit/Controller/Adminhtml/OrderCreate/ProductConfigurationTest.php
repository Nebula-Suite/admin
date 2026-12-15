<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Controller\Adminhtml\OrderCreate;

use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Session\Quote as QuoteSession;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Store\Model\Store;
use Nebula\Theme\Controller\Adminhtml\OrderCreate\ProductConfiguration;
use Nebula\Theme\Model\OrderCreate\Configure\ProductConfiguration as Configuration;
use PHPUnit\Framework\TestCase;

/**
 * The Configure dialog's endpoint answers only an admin who may create orders, and reads at most a picker's worth
 * of product ids from the request.
 */
class ProductConfigurationTest extends TestCase
{
    /** @var list<string> */
    private array $asked = [];

    /** @var array<string, bool> */
    private array $allowed = [];

    /** @var list<int> */
    private array $described = [];

    public function testAnAdminWithoutOrderCreateIsRefused(): void
    {
        $this->allowed = ['Magento_Sales::sales' => true, 'Magento_Sales::create' => false];

        self::assertFalse($this->isAllowed());
        self::assertSame(['Magento_Sales::create'], $this->asked);
    }

    public function testAnAdminWithOrderCreateIsLetIn(): void
    {
        $this->allowed = ['Magento_Sales::create' => true];

        self::assertTrue($this->isAllowed());
    }

    public function testOnlyPositiveIdsAreDescribedAndAtMostFifty(): void
    {
        $this->controller(['0', '-3', 'x', ...array_map('strval', range(1, 60))])->execute();

        self::assertSame(range(1, 50), $this->described);
    }

    private function isAllowed(): bool
    {
        $method = new \ReflectionMethod(ProductConfiguration::class, '_isAllowed');

        return (bool) $method->invoke($this->controller([]));
    }

    /**
     * @param list<string> $ids
     * @return \Nebula\Theme\Controller\Adminhtml\OrderCreate\ProductConfiguration
     */
    private function controller(array $ids): ProductConfiguration
    {
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturnCallback(function (string $resource): bool {
            $this->asked[] = $resource;

            return $this->allowed[$resource] ?? false;
        });
        $request = $this->createStub(HttpRequest::class);
        $request->method('getParam')->willReturnMap([['ids', [], $ids]]);
        $context = $this->createStub(Context::class);
        $context->method('getAuthorization')->willReturn($authorization);
        $context->method('getRequest')->willReturn($request);

        $json = $this->createStub(Json::class);
        $json->method('setData')->willReturnSelf();
        $jsonFactory = $this->createStub(JsonFactory::class);
        $jsonFactory->method('create')->willReturn($json);
        $session = $this->createStub(QuoteSession::class);
        $session->method('getStore')->willReturn($this->createStub(Store::class));
        $configuration = $this->createStub(Configuration::class);
        $configuration->method('describe')->willReturnCallback(function (array $ids): array {
            $this->described = $ids;

            return [];
        });

        return new ProductConfiguration($context, $jsonFactory, $session, $configuration);
    }
}
