<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Plugin;

use GraphQL\Language\Parser;
use GraphQL\Type\Schema;
use Magento\Framework\GraphQl\Exception\GraphQlAuthorizationException;
use Magento\Framework\GraphQl\Query\QueryParser;
use Magento\Framework\GraphQl\Query\QueryProcessor;
use Magento\GraphQl\Model\Query\ContextInterface;
use Nebula\Passkey\Model\Enrolment\TokenCustomerGate;
use Nebula\Passkey\Plugin\GraphQl\RequireSecondFactorOnGraphQl;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Which GraphQL documents the enrolment gate refuses.
 */
class RequireSecondFactorOnGraphQlTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function refusedDocuments(): array
    {
        return [
            'customer query' => ['{ customer { email } }'],
            'order placement' => ['mutation { placeOrder(input: {cart_id: "a"}) { order { order_number } } }'],
            'allowed field with a blocked one' => ['mutation { revokeCustomerToken { result } customer { email } }'],
            'blocked field behind a fragment' => ['{ ...F } fragment F on Query { customer { email } }'],
        ];
    }

    #[DataProvider('refusedDocuments')]
    public function testABlockedCustomerIsRefused(string $document): void
    {
        $this->expectException(GraphQlAuthorizationException::class);

        $this->call(true, $document);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function reachableDocuments(): array
    {
        return [
            'sign in again' => ['mutation { generateCustomerToken(email: "a", password: "b") { token } }'],
            'sign out' => ['mutation { revokeCustomerToken { result } }'],
            'introspection' => ['{ __schema { queryType { name } } }'],
        ];
    }

    #[DataProvider('reachableDocuments')]
    public function testSigningInAndOutStayReachable(string $document): void
    {
        $this->call(true, $document);

        $this->addToAssertionCount(1);
    }

    public function testAnUnblockedCustomerPasses(): void
    {
        $this->call(false, '{ customer { email } }');

        $this->addToAssertionCount(1);
    }

    private function call(bool $blocked, string $document): void
    {
        $gate = $this->createStub(TokenCustomerGate::class);
        $gate->method('refusal')->willReturn($blocked ? __('Enrol first') : null);

        $parser = $this->createStub(QueryParser::class);
        $parser->method('parse')->willReturnCallback(static fn (string $q) => Parser::parse($q));

        $context = $this->createStub(ContextInterface::class);
        $context->method('getUserType')->willReturn(3);
        $context->method('getUserId')->willReturn(5);

        (new RequireSecondFactorOnGraphQl($gate, $parser))->beforeProcess(
            $this->createStub(QueryProcessor::class),
            $this->createStub(Schema::class),
            $document,
            $context
        );
    }
}
