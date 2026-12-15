<?php

declare(strict_types=1);

namespace Nebula\Component\Api\V1;

interface FieldRendererInterface
{
    /**
     * @return string
     */
    public function getComponentName(): string;

    /**
     * @return string
     */
    public function getTemplate(): string;
}
