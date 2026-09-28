<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine\Converter\Form\Field;

use Nebula\UiBridge\Engine\Converter\Form\AbstractFormFieldConverter;
use Nebula\UiBridge\Engine\ConverterContext;
use Nebula\UiBridge\Engine\NodeContext;
use Nebula\UiBridge\Engine\NodeResult;

/**
 * Catch-all converter for `formElement="input"` and unspecified text fields.
 * Emits Nebula type `text`.
 */
class InputFieldConverter extends AbstractFormFieldConverter
{
    protected function matchesFormElement(NodeContext $node): bool
    {
        $cfg = $node->config;
        $element = $cfg['formElement'] ?? '';
        // Accept input or unknown — this is the fallback in the dispatcher.
        return $element === '' || $element === 'input' || $element === 'text';
    }

    public function convert(NodeContext $node, ConverterContext $ctx): NodeResult
    {
        return new NodeResult($this->baseField($node, 'text'));
    }
}
