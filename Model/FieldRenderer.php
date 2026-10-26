<?php

declare(strict_types=1);

namespace Nebula\Component\Model;

use Nebula\Component\Api\V1\FieldRendererInterface;

class FieldRenderer implements FieldRendererInterface
{
    public function __construct(
        private readonly string $componentName,
        private readonly string $template
    ) {
    }

    public function getComponentName(): string
    {
        return $this->componentName;
    }

    public function getTemplate(): string
    {
        return $this->template;
    }
}
