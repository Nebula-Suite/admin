<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine\Converter\Form\Field;

use Nebula\UiBridge\Engine\Converter\Form\AbstractFormFieldConverter;
use Nebula\UiBridge\Engine\ConverterContext;
use Nebula\UiBridge\Engine\NodeContext;
use Nebula\UiBridge\Engine\NodeResult;

class EmailFieldConverter extends AbstractFormFieldConverter
{
    protected function matchesFormElement(NodeContext $node): bool
    {
        $element = $node->config['formElement'] ?? '';
        if ($element === 'email') {
            return true;
        }
        // Some forms declare formElement="input" but include validate-email rule.
        if ($element === 'input' || $element === '' || $element === 'text') {
            $validation = $node->config['validation'] ?? [];
            return is_array($validation) && !empty($validation['validate-email']);
        }
        return false;
    }

    public function convert(NodeContext $node, ConverterContext $ctx): NodeResult
    {
        return new NodeResult($this->baseField($node, 'email'));
    }
}
