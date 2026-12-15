<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Exception;

/** A component the bridge cannot convert by design; the page still renders it another way. */
interface ExpectedConversionFailureInterface extends \Throwable
{
}
