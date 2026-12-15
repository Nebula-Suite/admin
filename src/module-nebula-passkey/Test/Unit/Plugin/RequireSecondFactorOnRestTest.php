<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Plugin;

use Magento\Authorization\Model\UserContextInterface;
use Magento\Framework\Webapi\Exception as WebapiException;
use Magento\Framework\Webapi\Rest\Request;
use Magento\Webapi\Controller\Rest\RequestValidator;
use Nebula\Passkey\Model\Enrolment\TokenCustomerGate;
use Nebula\Passkey\Plugin\Webapi\RequireSecondFactorOnRest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Which REST calls the enrolment gate refuses.
 */
class RequireSecondFactorOnRestTest extends TestCase
{
    public function testABlockedCustomerGets403(): void
    {
        $this->expectException(WebapiException::class);
        $this->expectExceptionCode(0);
        try {
            $this->call(true, '/V1/customers/me');
        } catch (WebapiException $e) {
            $this->assertSame(WebapiException::HTTP_FORBIDDEN, $e->getHttpCode());
            throw $e;
        }
    }

    public function testAnUnblockedCallPasses(): void
    {
        $this->call(false, '/V1/customers/me');

        $this->addToAssertionCount(1);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function reachablePaths(): array
    {
        return [
            'sign in again' => ['/V1/integration/customer/token'],
            'sign in again, trailing slash' => ['/V1/integration/customer/token/'],
            'web api token' => ['/V1/integration/customer/web-api-token'],
        ];
    }

    #[DataProvider('reachablePaths')]
    public function testTheTokenEndpointStaysReachable(string $path): void
    {
        $this->call(true, $path);

        $this->addToAssertionCount(1);
    }

    private function call(bool $blocked, string $path): void
    {
        $gate = $this->createStub(TokenCustomerGate::class);
        $gate->method('refusal')->willReturn($blocked ? __('Enrol first') : null);

        $userContext = $this->createStub(UserContextInterface::class);
        $userContext->method('getUserType')->willReturn(UserContextInterface::USER_TYPE_CUSTOMER);
        $userContext->method('getUserId')->willReturn(5);

        $request = $this->createStub(Request::class);
        $request->method('getPathInfo')->willReturn($path);

        (new RequireSecondFactorOnRest($gate, $userContext, $request))
            ->beforeValidate($this->createStub(RequestValidator::class));
    }
}
