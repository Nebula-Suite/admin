<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine\Converter\Form\Field;

use Nebula\UiBridge\Engine\Converter\Form\AbstractFormFieldConverter;
use Nebula\UiBridge\Engine\ConverterContext;
use Nebula\UiBridge\Engine\NodeContext;
use Nebula\UiBridge\Engine\NodeResult;

class WysiwygFieldConverter extends AbstractFormFieldConverter
{
    protected function matchesFormElement(NodeContext $node): bool
    {
        return ($node->config['formElement'] ?? '') === 'wysiwyg'
            || !empty($node->config['wysiwyg']);
    }

    public function convert(NodeContext $node, ConverterContext $ctx): NodeResult
    {
        $field = $this->baseField($node, 'wysiwyg');
        if (isset($node->config['wysiwygConfigData'])) {
            $field['wysiwygConfig'] = $node->config['wysiwygConfigData'];
        }
        return new NodeResult($field);
    }
}
