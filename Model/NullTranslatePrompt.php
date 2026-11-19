<?php

declare(strict_types=1);

namespace Nebula\Core\Model;

use Nebula\Core\Api\V1\TranslatePromptInterface;

/**
 * Default translate prompt: never prompts.
 */
class NullTranslatePrompt implements TranslatePromptInterface
{
    /**
     * @inheritDoc
     */
    public function isMarketingEnabled(): bool
    {
        return false;
    }

    /**
     * @inheritDoc
     */
    public function getDialogPayload(): array
    {
        return [];
    }
}
