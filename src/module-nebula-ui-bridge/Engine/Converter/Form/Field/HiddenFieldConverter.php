<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine\Converter\Form\Field;

use Nebula\UiBridge\Engine\Converter\Form\AbstractFormFieldConverter;
use Nebula\UiBridge\Engine\ConverterContext;
use Nebula\UiBridge\Engine\NodeContext;
use Nebula\UiBridge\Engine\NodeResult;

class HiddenFieldConverter extends AbstractFormFieldConverter
{
    protected function matchesFormElement(NodeContext $node): bool
    {
        $element = $node->config['formElement'] ?? '';
        if ($element === 'hidden') {
            return true;
        }
        // Fields declared visible=false render hidden in Magento; treat as hidden in Nebula.
        return ($element === 'input' || $element === '')
            && isset($node->config['visible']) && $node->config['visible'] === false;
    }

    public function convert(NodeContext $node, ConverterContext $ctx): NodeResult
    {
        $field = $this->baseField($node, 'hidden');
        $field['visible'] = false;
        return new NodeResult($field);
    }
}
