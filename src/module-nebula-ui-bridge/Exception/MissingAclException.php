<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Exception;

use Magento\Framework\Exception\AuthorizationException;

class MissingAclException extends AuthorizationException implements ExpectedConversionFailureInterface
{
}
