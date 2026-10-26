<?php

declare(strict_types=1);

namespace Nebula\Grid\Renderer\Column;

use Nebula\Component\Model\RendererPool;

/**
 * Decides which renderer renders a column:
 *   1. `renderer: "snippet.xyz"` → {@see SnippetRenderer}.
 *   2. `template: "..."` or `renderer: "Vendor_Module::..."` → {@see TemplateRenderer}.
 *   3. Otherwise → {@see RendererPool::getColumnRenderer($column['type'])}.
 *
 * It also normalizes the cell value before handing it over: `index` remapping,
 * booleans, and the `emptyText` fallback.
 */
class ColumnDispatcher
{
    public function __construct(
        private readonly RendererPool $rendererPool,
        private readonly SnippetRenderer $snippetRenderer,
        private readonly TemplateRenderer $templateRenderer
    ) {
    }

    /**
     * @param array<string, mixed> $column
     * @param array<string, mixed> $item
     */
    public function render(array $column, string $key, array $item): string
    {
        // Column display value honors `index`: when a column's DB field differs
        // from its JSON key (e.g. key `status` backed by `status_id`, or
        // `created_at` backed by the aliased `review_created_at`), expose that
        // field's value under the column key so every renderer's `$item[$key]`
        // lookup resolves correctly. Mirrors how filter/sort honor the index.
        $index = (string) ($column['index'] ?? '');
        if ($index !== '' && $index !== $key && array_key_exists($index, $item)) {
            $item[$key] = $item[$index];
        }

        // Normalize booleans to "1"/"0" so badge/select option lookups resolve
        // (a raw false stringifies to "" and would miss the "0" option). Boolean
        // rendering is unaffected: (bool)"0" === false, (bool)"1" === true.
        if (is_bool($item[$key] ?? null)) {
            $item[$key] = $item[$key] ? '1' : '0';
        }

        // `emptyText` is substituted into the row rather than returned as
        // markup, so the column's own renderer still escapes it and the cell
        // keeps whatever wrapper that renderer gives every other cell.
        $emptyText = (string) ($column['emptyText'] ?? '');
        if ($emptyText !== '' && ($item[$key] ?? '') === '') {
            $item[$key] = $emptyText;
        }

        $renderer = (string) ($column['renderer'] ?? '');

        if (str_starts_with($renderer, 'snippet.')) {
            return $this->snippetRenderer->render($column, $key, $item);
        }

        if (!empty($column['template']) || str_contains($renderer, '::')) {
            return $this->templateRenderer->render($column, $key, $item);
        }

        $type = (string) ($column['type'] ?? 'text');

        return $this->rendererPool->getColumnRenderer($type)->render($column, $key, $item);
    }
}
