<?php

declare(strict_types=1);

namespace Nebula\Form\Model\Field;

interface WysiwygRendererInterface
{
    public function render(
        string $fieldId,
        string $fieldName,
        string $value,
        string $json,
        string $validateAttr,
        string $inputClass
    ): string;
}
