<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine\Converter\Form\Field;

use Nebula\UiBridge\Engine\Converter\Form\AbstractFormFieldConverter;
use Nebula\UiBridge\Engine\ConverterContext;
use Nebula\UiBridge\Engine\NodeContext;
use Nebula\UiBridge\Engine\NodeResult;

class NumberFieldConverter extends AbstractFormFieldConverter
{
    protected function matchesFormElement(NodeContext $node): bool
    {
        $element = $node->config['formElement'] ?? '';
        if ($element === 'number') {
            return true;
        }
        // Some XMLs declare numeric inputs via formElement="input" + dataType="number".
        if (($element === 'input' || $element === '') && ($node->config['dataType'] ?? '') === 'number') {
            return true;
        }
        return false;
    }

    public function convert(NodeContext $node, ConverterContext $ctx): NodeResult
    {
        return new NodeResult($this->baseField($node, 'number'));
    }
}
