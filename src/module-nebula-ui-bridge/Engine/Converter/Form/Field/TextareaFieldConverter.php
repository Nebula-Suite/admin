<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine\Converter\Form\Field;

use Nebula\UiBridge\Engine\Converter\Form\AbstractFormFieldConverter;
use Nebula\UiBridge\Engine\ConverterContext;
use Nebula\UiBridge\Engine\NodeContext;
use Nebula\UiBridge\Engine\NodeResult;

class TextareaFieldConverter extends AbstractFormFieldConverter
{
    protected function matchesFormElement(NodeContext $node): bool
    {
        return ($node->config['formElement'] ?? '') === 'textarea';
    }

    public function convert(NodeContext $node, ConverterContext $ctx): NodeResult
    {
        $field = $this->baseField($node, 'textarea');
        if (isset($node->config['rows'])) {
            $field['rows'] = (int) $node->config['rows'];
        }
        return new NodeResult($field);
    }
}
