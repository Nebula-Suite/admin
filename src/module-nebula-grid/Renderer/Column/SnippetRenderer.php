<?php

declare(strict_types=1);

namespace Nebula\Grid\Renderer\Column;

use Magento\Framework\Escaper;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\LayoutInterface;
use Nebula\Component\Api\V1\SnippetResolverInterface;
use Nebula\Component\Model\PhtmlRenderer;
use Nebula\Component\Model\RendererPool;
use Nebula\Component\Model\SnippetViewModelRegistry;

/**
 * Dispatches a column whose `renderer` starts with `snippet.` — resolves the
 * named snippet and renders its template with the standard cell context, plus
 * the snippet's registered ViewModel under `view_model` when it has one.
 *
 * The ViewModel lookup mirrors {@see \Nebula\Form\Model\Form\SectionRenderer},
 * which had been the only renderer consulting the registry. A snippet used by
 * both a grid column and a form section would therefore get its ViewModel in
 * the form and not in the grid, and templates guard that with a hard throw —
 * `theme_preview` is the first snippet shared that way and it took the grid
 * down until this was added.
 */
class SnippetRenderer extends AbstractColumnRenderer
{
    public function __construct(
        Escaper $escaper,
        UrlInterface $urlBuilder,
        LayoutInterface $layout,
        PhtmlRenderer $phtmlRenderer,
        private readonly SnippetResolverInterface $snippetResolver,
        private readonly SnippetViewModelRegistry $viewModelRegistry,
        private readonly RendererPool $rendererPool
    ) {
        parent::__construct($escaper, $urlBuilder, $layout, $phtmlRenderer);
    }

    public function getComponentName(): string
    {
        return 'nebulaColumn_snippet';
    }

    public function getTemplate(): string
    {
        // Intentionally empty — template is resolved per-column from the snippet.
        return '';
    }

    public function render(array $column, string $key, array $item): string
    {
        $renderer = (string) ($column['renderer'] ?? '');
        $snippetId = str_starts_with($renderer, 'snippet.') ? substr($renderer, 8) : '';
        $viewModel = $snippetId !== '' ? $this->viewModelRegistry->get($snippetId) : null;

        if ($snippetId !== '') {
            $snippet = $this->snippetResolver->resolve($snippetId);
            $column = array_merge($snippet, $column);
            unset($column['renderer']);
        }

        $template = (string) ($column['template'] ?? '');

        if ($template === '') {
            // A snippet can declare a registered column type without a PHTML
            // template. Delegate so boolean/badge snippets use the same public
            // renderers as columns declaring their type directly.
            $type = (string) ($column['type'] ?? '');
            if ($type !== '' && $this->rendererPool->hasColumnRenderer($type)) {
                return $this->rendererPool->getColumnRenderer($type)->render($column, $key, $item);
            }
            return $this->escaper->escapeHtml((string) ($item[$key] ?? ''));
        }

        return $this->phtmlRenderer->render(
            $this->layout,
            $template,
            [
                'column' => $column,
                'key' => $key,
                'item' => $item,
                'value' => $item[$key] ?? null,
                'view_model' => $viewModel,
                // The shared half of the contract. `item` and `form_block` are
                // caller-specific and stay for the templates already using them,
                // but a snippet rendered by both a column and a fieldset had to
                // sniff which caller it got and then dig the same field out of
                // two different shapes. `record` is that field's home in both,
                // and `nebula_context` names the caller, so a template that
                // legitimately renders differently — a thumbnail in a cell, full
                // size in a section — can say so rather than infer it. D12.
                'record' => $item,
                'nebula_context' => 'grid',
            ]
        );
    }
}
