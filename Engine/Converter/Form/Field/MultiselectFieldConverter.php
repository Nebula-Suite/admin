<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine\Converter\Form\Field;

use Psr\Log\LoggerInterface;
use Nebula\UiBridge\Engine\Converter\Form\AbstractFormFieldConverter;
use Nebula\UiBridge\Engine\ConverterContext;
use Nebula\UiBridge\Engine\NodeContext;
use Nebula\UiBridge\Engine\NodeResult;
use Nebula\UiBridge\Engine\OptionSourceExtractor;

class MultiselectFieldConverter extends AbstractFormFieldConverter
{
    public function __construct(
        private readonly OptionSourceExtractor $optionSourceExtractor,
        ?LoggerInterface $logger = null
    ) {
        parent::__construct($logger);
    }

    protected function matchesFormElement(NodeContext $node): bool
    {
        return ($node->config['formElement'] ?? '') === 'multiselect';
    }

    public function convert(NodeContext $node, ConverterContext $ctx): NodeResult
    {
        $field = $this->baseField($node, 'multiselect');
        $field['options'] = $this->flattenOptions($node->config);

        $fqcn = $this->optionSourceExtractor->lookup($ctx->componentName, $node->name);
        if ($fqcn !== null) {
            $field['optionsSource'] = $fqcn;
        }

        return new NodeResult($field);
    }
}
