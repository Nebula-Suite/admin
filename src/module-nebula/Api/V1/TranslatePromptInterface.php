<?php

declare(strict_types=1);

namespace Nebula\Core\Api\V1;

/**
 * The locked-feature prompt Quill shows in place of the AI translate button, without knowing
 * which module answers. Core binds a null implementation; a marketing module may prefer its own.
 */
interface TranslatePromptInterface
{
    /**
     * Whether a locked-feature prompt may be shown when the feature is not available.
     */
    public function isMarketingEnabled(): bool;

    /**
     * Dialog payload for the locked-feature prompt.
     *
     * @return array<string, mixed>
     */
    public function getDialogPayload(): array;
}
