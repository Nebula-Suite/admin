<?php

declare(strict_types=1);

namespace Nebula\Grid\Renderer\Column;

class BadgeRenderer extends AbstractColumnRenderer
{
    /**
     * Canonical badge tone → chip modifier. These were Tailwind pairs
     * (`bg-green-100 text-green-800`, …), which only worked in dark mode because the
     * bridge remaps that scale; the modifiers are token-driven, so a badge is one colour
     * decision per tone rather than two hard-coded steps of a hue.
     *
     * @var array<string, string>
     */
    public const BADGE_CLASS_MAP = [
        'success' => 'nebula-chip--ok',
        'error' => 'nebula-chip--error',
        'warning' => 'nebula-chip--warning',
        'info' => 'nebula-chip--info',
        'neutral' => 'nebula-chip--muted',
    ];

    public function getComponentName(): string
    {
        return 'nebulaColumn_badge';
    }

    public function getTemplate(): string
    {
        return 'Nebula_Grid::column/badge.phtml';
    }

    protected function toViewData(array $column, string $key, array $item): array
    {
        $value = $item[$key] ?? null;
        $option = $column['options'][(string) $value] ?? null;

        if ($option === null) {
            return [
                'column' => $column,
                'key' => $key,
                'item' => $item,
                'value' => $value,
                'has_option' => false,
            ];
        }

        $class = (string) ($option['class'] ?? 'neutral');

        return [
            'column' => $column,
            'key' => $key,
            'item' => $item,
            'value' => $value,
            'has_option' => true,
            'label' => (string) ($option['label'] ?? (string) $value),
            'tw_class' => self::BADGE_CLASS_MAP[$class] ?? $class,
        ];
    }
}
