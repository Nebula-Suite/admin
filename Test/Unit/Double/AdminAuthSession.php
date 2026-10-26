<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit\Double;

use Magento\Backend\Model\Auth\Session;
use Magento\User\Model\User;

/**
 * A `Magento\Backend\Model\Auth\Session` that admits `getUser()` exists.
 *
 * Core declares it only as an `@method` docblock tag — the call is answered by
 * `SessionManager::__call()`, which reaches into session storage. PHPUnit 11
 * let a test paper over that with `MockBuilder::addMethods()`; PHPUnit 12
 * removed it, on the reasonable grounds that mocking a method nothing declares
 * is a test asserting against a fiction.
 *
 * Declaring it here instead keeps the fiction in one place and makes it typed:
 * the signature below is exactly what core's docblock promises, so a mock built
 * from this class is checked against the same contract production code relies
 * on. If core ever declares a real `getUser()` with a different signature, this
 * class stops compiling — which is the point.
 *
 * Abstract because nothing should instantiate it; `createMock()` on an abstract
 * class generates a concrete double, which is all any caller wants.
 *
 * Lives in NebulaComponent because three modules' tests need it and everything
 * sequences after NebulaComponent. Test-only: no production code refers to it.
 */
abstract class AdminAuthSession extends Session
{
    abstract public function getUser(): ?User;
}
