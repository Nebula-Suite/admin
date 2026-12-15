<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Controller\Adminhtml\Problem;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use Nebula\Theme\Controller\Adminhtml\Problem\MassUnsubscribe;

#[AllowMockObjectsWithoutExpectations]
class MassUnsubscribeTest extends MassActionTestCase
{
    protected function controllerClass(): string
    {
        return MassUnsubscribe::class;
    }

    protected function walkedMethod(): string
    {
        return 'unsubscribe';
    }

    protected function successMessage(): string
    {
        return 'We unsubscribed the people you identified.';
    }
}
