<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine\Converter\Form\Field;

use Nebula\UiBridge\Engine\Converter\Form\AbstractFormFieldConverter;
use Nebula\UiBridge\Engine\ConverterContext;
use Nebula\UiBridge\Engine\NodeContext;
use Nebula\UiBridge\Engine\NodeResult;

class DateFieldConverter extends AbstractFormFieldConverter
{
    protected function matchesFormElement(NodeContext $node): bool
    {
        return ($node->config['formElement'] ?? '') === 'date';
    }

    public function convert(NodeContext $node, ConverterContext $ctx): NodeResult
    {
        $field = $this->baseField($node, 'date');
        if (isset($node->config['dateFormat'])) {
            $field['dateFormat'] = (string) $node->config['dateFormat'];
        }
        if (isset($node->config['timeOffset'])) {
            $field['timeOffset'] = (int) $node->config['timeOffset'];
        }
        return new NodeResult($field);
    }
}
