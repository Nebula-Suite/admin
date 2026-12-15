<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine\Converter\Listing;

use Nebula\UiBridge\Api\NodeConverterInterface;
use Nebula\UiBridge\Engine\ConverterContext;
use Nebula\UiBridge\Engine\NodeContext;
use Nebula\UiBridge\Engine\NodeResult;

class MassActionConverter implements NodeConverterInterface
{
    public function supports(NodeContext $node): bool
    {
        return $node->componentType === 'massaction';
    }

    public function convert(NodeContext $node, ConverterContext $ctx): NodeResult
    {
        $actions = [];
        foreach ($node->children as $name => $child) {
            $cfg = $child['config'] ?? [];
            $url = $cfg['url'] ?? null;
            if ($url === null) {
                continue;
            }
            $action = [
                'id' => $name,
                'label' => $cfg['label'] ?? $name,
                'url' => (string) $url,
            ];
            $confirm = $this->confirmMessage($cfg['confirm'] ?? null);
            if ($confirm !== null) {
                $action['confirm'] = $confirm;
            }
            $actions[] = $action;
        }
        return new NodeResult($actions);
    }

    /**
     * Nebula's grid schema takes a mass action's confirmation as one string
     * (`$defs/massAction/properties/confirm`), and the toolbar translates it with `__()`.
     * Magento keeps it as `{title, message}`; the message is the question, the title the fallback.
     *
     * @param mixed $confirm
     * @return string|null
     */
    private function confirmMessage(mixed $confirm): ?string
    {
        if (is_array($confirm)) {
            return $this->text($confirm['message'] ?? null) ?? $this->text($confirm['title'] ?? null);
        }

        return $this->text($confirm);
    }

    /**
     * A non-empty string from a string, a Phrase or a scalar; null otherwise.
     *
     * @param mixed $value
     * @return string|null
     */
    private function text(mixed $value): ?string
    {
        if (!is_scalar($value) && !$value instanceof \Stringable) {
            return null;
        }
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
