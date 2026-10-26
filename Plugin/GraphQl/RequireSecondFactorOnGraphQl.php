<?php

declare(strict_types=1);

namespace Nebula\Passkey\Plugin\GraphQl;

use GraphQL\Language\AST\DocumentNode;
use GraphQL\Language\AST\FieldNode;
use GraphQL\Language\AST\OperationDefinitionNode;
use GraphQL\Type\Schema;
use Magento\Framework\GraphQl\Exception\GraphQlAuthorizationException;
use Magento\Framework\GraphQl\Query\QueryParser;
use Magento\Framework\GraphQl\Query\QueryProcessor;
use Magento\Framework\GraphQl\Query\Resolver\ContextInterface as BaseContextInterface;
use Magento\GraphQl\Model\Query\ContextInterface;
use Nebula\Passkey\Model\Enrolment\TokenCustomerGate;

/**
 * Answers 403 to a GraphQL query made with the customer token of someone the second factor gate holds back.
 *
 * A document is let through only when every top level field in it is on the allowlist, so a
 * request cannot ride an allowed field along with a blocked one. Introspection fields count as
 * allowed: they expose the schema, not the customer.
 */
class RequireSecondFactorOnGraphQl
{
    /**
     * Top level fields that stay reachable: replacing a token, and ending one.
     */
    private const ALLOWED_FIELDS = [
        'generateCustomerToken',
        'revokeCustomerToken',
        '__typename',
        '__schema',
        '__type',
    ];

    /**
     * @param \Nebula\Passkey\Model\Enrolment\TokenCustomerGate $gate
     * @param \Magento\Framework\GraphQl\Query\QueryParser $queryParser
     */
    public function __construct(
        private readonly TokenCustomerGate $gate,
        private readonly QueryParser $queryParser
    ) {
    }

    /**
     * @param \Magento\Framework\GraphQl\Query\QueryProcessor $subject
     * @param \GraphQL\Type\Schema $schema
     * @param \GraphQL\Language\AST\DocumentNode|string $source
     * @param \Magento\Framework\GraphQl\Query\Resolver\ContextInterface|null $contextValue
     * @param array|null $variableValues
     * @param string|null $operationName
     * @return void
     * @throws \Magento\Framework\GraphQl\Exception\GraphQlAuthorizationException
     */
    public function beforeProcess(
        QueryProcessor $subject,
        Schema $schema,
        DocumentNode|string $source,
        ?BaseContextInterface $contextValue = null,
        ?array $variableValues = null,
        ?string $operationName = null
    ): void {
        if (!$contextValue instanceof ContextInterface) {
            return;
        }

        $refusal = $this->gate->refusal($contextValue->getUserType(), $contextValue->getUserId());
        if ($refusal === null) {
            return;
        }

        $document = is_string($source) ? $this->queryParser->parse($source) : $source;
        if (!$this->onlyAllowedFields($document)) {
            throw new GraphQlAuthorizationException($refusal);
        }
    }

    /**
     * @param \GraphQL\Language\AST\DocumentNode $document
     * @return bool
     */
    private function onlyAllowedFields(DocumentNode $document): bool
    {
        foreach ($document->definitions as $definition) {
            if (!$definition instanceof OperationDefinitionNode) {
                continue;
            }
            foreach ($definition->selectionSet->selections as $selection) {
                // A fragment spread or inline fragment hides its fields, so it is not trusted.
                if (!$selection instanceof FieldNode || !in_array($selection->name->value, self::ALLOWED_FIELDS, true)) {
                    return false;
                }
            }
        }

        return true;
    }
}
