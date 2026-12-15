<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Exception;

class UnsupportedFieldsException extends \UnexpectedValueException implements ExpectedConversionFailureInterface
{
}
