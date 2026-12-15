<?php

declare(strict_types=1);

namespace Nebula\Upgrade\Test\Unit\Model;

use Nebula\Upgrade\Model\TranslatePrompt;
use Nebula\Upgrade\Model\Upsell;
use PHPUnit\Framework\TestCase;

class TranslatePromptTest extends TestCase
{
    public function testDelegatesToTheUpsellForTheTranslateFeature(): void
    {
        $upsell = $this->createMock(Upsell::class);
        $upsell->method('isMarketingEnabled')->willReturn(true);
        $upsell->method('getUpsell')->with('ai_translate')->willReturn(['title' => 'AI Translate']);

        $prompt = new TranslatePrompt($upsell);

        $this->assertTrue($prompt->isMarketingEnabled());
        $this->assertSame(['title' => 'AI Translate'], $prompt->getDialogPayload());
    }
}
