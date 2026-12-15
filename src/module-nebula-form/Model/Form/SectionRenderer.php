<?php

declare(strict_types=1);

namespace Nebula\Form\Model\Form;

use Magento\Framework\Escaper;
use Magento\Framework\View\LayoutInterface;
use Nebula\Component\Api\V1\SnippetResolverInterface;
use Nebula\Component\Model\PhtmlRenderer;
use Nebula\Component\Model\SnippetViewModelRegistry;

/**
 * Renders a form "section" defined by a `renderer` string that either:
 *   - starts with `snippet.<id>` (resolves the snippet's template), or
 *   - contains `::` (a direct `Vendor_Module::path/to.phtml` reference).
 *
 * Extracted from Form/EavForm blocks so they stop owning the markup
 * assembly logic. Also injects any DI-registered ViewModel for the
 * snippet into the template context under `view_model` so phtml
 * partials never touch ObjectManager.
 */
class SectionRenderer
{
    public function __construct(
        private readonly SnippetResolverInterface $snippetResolver,
        private readonly PhtmlRenderer $phtmlRenderer,
        private readonly Escaper $escaper,
        private readonly SnippetViewModelRegistry $viewModelRegistry
    ) {
    }

    /**
     * @param array<string, mixed> $section
     * @param array<string, mixed> $context block_name + entity + entity_data for the template
     */
    public function render(LayoutInterface $layout, array $section, array $context = []): string
    {
        $renderers = $section['renderers'] ?? [];

        if (empty($renderers) && !empty($section['renderer'])) {
            $renderers = [(string) $section['renderer']];
        }

        if (empty($renderers)) {
            return '';
        }

        $html = '';
        foreach ($renderers as $renderer) {
            $html .= $this->renderOne((string) $renderer, $section, $context, $layout);
        }

        return $html;
    }

    /**
     * @param array<string, mixed> $section
     * @param array<string, mixed> $context
     */
    private function renderOne(string $renderer, array $section, array $context, LayoutInterface $layout): string
    {
        if ($renderer === '') {
            return '';
        }

        if (str_starts_with($renderer, 'snippet.')) {
            $snippetId = substr($renderer, 8);
            $snippet = $this->snippetResolver->resolve($snippetId);
            $template = (string) ($snippet['template'] ?? '');

            if ($template === '') {
                return $this->placeholder($snippetId);
            }

            $data = array_merge($context, $this->sharedContext($context), ['section' => $section]);
            $viewModel = $this->viewModelRegistry->get($snippetId);
            if ($viewModel !== null) {
                $data['view_model'] = $viewModel;
            }

            return $this->phtmlRenderer->render($layout, $template, $data);
        }

        if (str_contains($renderer, '::')) {
            return $this->phtmlRenderer->render(
                $layout,
                $renderer,
                array_merge($context, $this->sharedContext($context), ['section' => $section])
            );
        }

        return '';
    }

    /**
     * The half of the template context this renderer and the grid's column
     * renderer agree on, so a snippet used by both stops having to sniff which
     * caller it got. `entity_data` and `form_block` are this side's own
     * vocabulary and stay; `record` is where the row lives in both, and
     * `nebula_context` names the caller for the templates that genuinely render
     * differently in a cell than in a section.
     *
     * {@see \Nebula\Grid\Renderer\Column\SnippetRenderer} is the other
     * half, and OPEN-WAVES D12 is why both exist.
     *
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    private function sharedContext(array $context): array
    {
        $record = $context['entity_data'] ?? [];

        return [
            'record' => is_array($record) ? $record : [],
            'nebula_context' => 'form',
        ];
    }

    private function placeholder(string $snippetName): string
    {
        return '<div class="nebula-empty-hint">'
            . 'Snippet: ' . $this->escaper->escapeHtml($snippetName) . ' (coming soon)'
            . '</div>';
    }
}
