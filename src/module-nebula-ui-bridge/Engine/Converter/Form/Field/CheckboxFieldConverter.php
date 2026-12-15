<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine\Converter\Form\Field;

use Nebula\UiBridge\Engine\Converter\Form\AbstractFormFieldConverter;
use Nebula\UiBridge\Engine\ConverterContext;
use Nebula\UiBridge\Engine\NodeContext;
use Nebula\UiBridge\Engine\NodeResult;

class CheckboxFieldConverter extends AbstractFormFieldConverter
{
    protected function matchesFormElement(NodeContext $node): bool
    {
        $element = $node->config['formElement'] ?? '';
        return $element === 'checkbox' || $element === 'singlecheckbox';
    }

    public function convert(NodeContext $node, ConverterContext $ctx): NodeResult
    {
        $field = $this->baseField($node, 'checkbox');
        if (isset($node->config['valueMap']) && is_array($node->config['valueMap'])) {
            $field['valueMap'] = $node->config['valueMap'];
        }
        if (isset($node->config['prefer'])) {
            $field['prefer'] = (string) $node->config['prefer'];
        }
        return new NodeResult($field);
    }
}
