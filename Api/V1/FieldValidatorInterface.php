<?php

declare(strict_types=1);

namespace Nebula\Form\Api\V1;

interface FieldValidatorInterface
{
    public function validate(string $field, mixed $value, array $rules): ?string;
}
