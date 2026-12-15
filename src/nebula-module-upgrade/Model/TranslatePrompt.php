<?php

declare(strict_types=1);

namespace Nebula\Upgrade\Model;

use Nebula\Core\Api\V1\TranslatePromptInterface;

/**
 * Backs the Quill translate prompt with the Pro upsell catalogue and its enabled toggle.
 */
class TranslatePrompt implements TranslatePromptInterface
{
    private const FEATURE = 'ai_translate';

    public function __construct(
        private readonly Upsell $upsell
    ) {
    }

    /**
     * @inheritDoc
     */
    public function isMarketingEnabled(): bool
    {
        return $this->upsell->isMarketingEnabled();
    }

    /**
     * @inheritDoc
     */
    public function getDialogPayload(): array
    {
        return $this->upsell->getUpsell(self::FEATURE);
    }
}
