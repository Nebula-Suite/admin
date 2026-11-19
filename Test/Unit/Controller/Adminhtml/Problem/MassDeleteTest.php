<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Controller\Adminhtml\Problem;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use Nebula\Theme\Controller\Adminhtml\Problem\MassDelete;

#[AllowMockObjectsWithoutExpectations]
class MassDeleteTest extends MassActionTestCase
{
    protected function controllerClass(): string
    {
        return MassDelete::class;
    }

    protected function walkedMethod(): string
    {
        return 'delete';
    }

    protected function successMessage(): string
    {
        return 'The problems you identified have been deleted.';
    }
}
