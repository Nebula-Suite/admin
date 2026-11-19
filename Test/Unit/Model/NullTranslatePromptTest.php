<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\Model;

use Nebula\Core\Model\NullTranslatePrompt;
use PHPUnit\Framework\TestCase;

class NullTranslatePromptTest extends TestCase
{
    public function testNeverPrompts(): void
    {
        $prompt = new NullTranslatePrompt();

        $this->assertFalse($prompt->isMarketingEnabled());
        $this->assertSame([], $prompt->getDialogPayload());
    }
}
