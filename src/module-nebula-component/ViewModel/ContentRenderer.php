<?php

declare(strict_types=1);

namespace Nebula\Component\ViewModel;

use Magento\Framework\Escaper;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\LayoutInterface;
use Psr\Log\LoggerInterface;
use Nebula\Component\Model\Component\Registry;
use Nebula\Component\Model\ViewModelRegistry;
use Throwable;

/**
 * Renders a Nebula Content tree (an array of node arrays) into HTML.
 *
 * Each node is resolved to its component's storefront template (from the component
 * definition's `template`, or convention `Nebula_CmsFrontend::component/<type>.phtml`)
 * and rendered via a Template block; templates recurse into children through this view model.
 *
 * The FREE storefront rendering engine (Nebula_Component): it renders a decoded tree and
 * depends only on the free component Registry + ViewModelRegistry. It deliberately does NOT decode
 * the stored-content envelope — that (the Serializer) is the paid content-storage concern; the paid
 * filter plugins decode and hand a tree array to renderTree().
 */
class ContentRenderer implements ArgumentInterface
{
    private bool $editMode = false;

    public function __construct(
        private readonly Registry $registry,
        private readonly LayoutInterface $layout,
        private readonly Escaper $escaper,
        private readonly ViewModelRegistry $viewModels,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * A label for the thing being rendered, used only in the log line when a node throws.
     *
     * The renderer does not and should not know what a category, a CMS page or a hero is — it is
     * handed a tree. But "a banner component threw" is a much worse log line than "a banner
     * component threw while rendering category 42", and the caller is the only one who knows the
     * second half. Optional: an unlabelled render still logs, it just says less.
     */
    public function withContext(string $context): self
    {
        $this->context = $context;

        return $this;
    }

    private string $context = '';

    /**
     * Build an escaped inline `style="..."` attribute from CSS declarations, skipping empty
     * values. Storefront CSP permits inline styles (see docs/architecture/csp-research.md), so
     * components use this for genuinely dynamic values (colour, gradient, arbitrary size) instead
     * of inventing class tokens. Returns '' (no attribute) when nothing is set.
     *
     * @param array<string, string|null> $declarations  property => value
     */
    public function styleAttr(array $declarations): string
    {
        $parts = [];
        foreach ($declarations as $property => $value) {
            $value = trim((string) $value);
            if ($value !== '') {
                $parts[] = $property . ': ' . $value;
            }
        }

        return $parts === [] ? '' : ' style="' . $this->escaper->escapeHtmlAttr(implode('; ', $parts)) . '"';
    }

    /**
     * Edit mode tags each node's root element with data-nebula-uid so the editor's
     * preview iframe can map clicks back to nodes. Off for the live storefront.
     */
    public function withEditMode(bool $editMode): self
    {
        $this->editMode = $editMode;

        return $this;
    }

    /**
     * True when rendering for the editor's preview iframe (vs the live storefront).
     * Components that duplicate children for visual effect (e.g. the ticker's
     * seamless loop) suppress the decorative copy here so the editor shows the
     * author's content exactly once.
     */
    public function isEditMode(): bool
    {
        return $this->editMode;
    }

    /**
     * How deep a tree may nest before rendering stops.
     *
     * Recursion here is unbounded in the sense that matters: the renderer does not call itself, the
     * TEMPLATES call back into it through renderChildren(), so a cycle or a hand-built payload is a
     * stack overflow rather than a slow page — and PHP does not survive one gracefully. The editor's
     * outline caps nesting at 12; this is looser on purpose, because its job is to bound untrusted
     * input rather than to enforce the editor's limit. Content deeper than this is corrupt.
     */
    private const MAX_DEPTH = 20;

    /**
     * The root node types that have no width of their own. Only these are wrapped in the page
     * container, so they line up with the rows around them. Rows draw their own container and
     * components such as a banner are full-bleed by design.
     */
    private const WIDTHLESS_ROOT_TYPES = ['html', 'text', 'heading'];

    /**
     * The `nebula-` prefix is load-bearing: the storefront theme pins `.px-4` to 1rem inside any
     * `[class*="nebula-"]` element, which is why a row's padding stays 16px at every width. Without
     * it this wrapper would pad 32px at lg and sit 16px right of the rows.
     */
    private const ROOT_CONTAINER_CLASSES = 'nebula-root-container max-w-7xl mx-auto px-4 sm:px-6 lg:px-8';

    /** Current nesting level, tracked across the template callbacks that drive the recursion. */
    private int $depth = 0;

    /**
     * THE FAILURE BOUNDARY IS PER NODE, AND IT LIVES HERE.
     *
     * Every surface that renders Nebula content comes through this method, so this is the layer
     * that gets to decide what a broken component costs. Until 2026-08-13 it decided nothing and
     * each caller re-decided for itself — `CategoryHero::html()` wrapped the whole render in
     * `try { … } catch (\Throwable) { return ''; }`, so ONE throwing component discarded EVERY
     * other component, returned an empty string, and wrote nothing to any log. The page fell back
     * to no hero, which is indistinguishable from a merchant who never configured one. Two
     * separate sessions independently picked that out as the single worst failure mode in the
     * estate, and it had already cost real diagnosis time once.
     *
     * A hero missing one banner is visible, diagnosable and recoverable. A hero missing everything
     * with an empty log is none of those.
     *
     * So: render each node, and on a throw emit nothing FOR THAT NODE, log the component type and
     * whatever context the caller set, and carry on with its siblings. Callers keep an outer catch
     * as a last resort — this cannot help with a throw from outside the loop, such as decoding —
     * but they no longer own the per-component decision, and no future surface adapter has to
     * rediscover it. That is the house rule about fixing at the highest ownership layer, applied to
     * error handling rather than to markup.
     *
     * In edit mode the node is replaced by a comment naming the type. The author needs to know why
     * a component vanished from the preview, and the same reasoning already governs `tagRoot()`
     * when it cannot find a root element. It never reaches a storefront page.
     *
     * @param array<int, array<string, mixed>> $nodes
     */
    public function renderTree(array $nodes): string
    {
        if ($this->depth >= self::MAX_DEPTH) {
            return '';
        }

        $html = '';
        foreach ($nodes as $node) {
            if (!is_array($node)) {
                continue;
            }

            try {
                $html .= $this->wrapRootNode($node, $this->renderNode($node));
            } catch (Throwable $exception) {
                $html .= $this->reportBrokenNode($node, $exception);
            }
        }

        return $html;
    }

    /**
     * Put a width-less root-level node inside the page container.
     *
     * Runs after tagRoot(), so data-nebula-uid stays on the node's own root element rather than on
     * the wrapper.
     *
     * @param array<string, mixed> $node
     * @param string $html
     *
     * @return string
     */
    private function wrapRootNode(array $node, string $html): string
    {
        if ($this->depth > 0 || trim($html) === '' || !in_array($node['type'] ?? null, self::WIDTHLESS_ROOT_TYPES, true)) {
            return $html;
        }

        return '<div class="' . self::ROOT_CONTAINER_CLASSES . '">' . $html . '</div>';
    }

    /**
     * Log a node that threw, and return what stands in for it.
     *
     * `error`, not `warning`: the merchant published content that is not reaching the page. It is
     * not a degraded nicety like a missing thumbnail, and someone should see it in a log review.
     *
     * The exception is passed under `exception` so Magento's handler renders the trace, and the
     * type and uid are separate fields rather than only interpolated into the message, so the line
     * is greppable by component type across a whole log.
     *
     * @param array<string, mixed> $node
     */
    private function reportBrokenNode(array $node, Throwable $exception): string
    {
        $type = isset($node['type']) && is_string($node['type']) ? $node['type'] : 'unknown';
        $uid = isset($node['uid']) && is_string($node['uid']) ? $node['uid'] : '';

        $this->logger->error(
            sprintf(
                'Nebula content: the "%s" component threw and was skipped%s. Its siblings rendered.',
                $type,
                $this->context !== '' ? ' while rendering ' . $this->context : ''
            ),
            [
                'nebula_component' => $type,
                'nebula_uid' => $uid,
                'nebula_context' => $this->context,
                'exception' => $exception,
            ]
        );

        if (!$this->editMode) {
            return '';
        }

        // The injected Escaper rather than htmlspecialchars(): the two calls in tagRoot() predate
        // it being available here and are left alone, but new code has no reason to add a third
        // Magento2.Functions.DiscouragedFunction warning to this file.
        return '<!-- nebula: the ' . $this->escaper->escapeHtml($type)
            . ' component threw while rendering and was skipped -->';
    }

    /**
     * Render a node's children (called from component templates for containers).
     *
     * This is the only path that deepens the tree, so it is the only place the counter moves. The
     * decrement is in a finally: a component template that throws must not leave every later
     * sibling rendering as if it were 12 levels down.
     *
     * @param array<string, mixed> $node
     */
    public function renderChildren(array $node): string
    {
        $children = $node['children'] ?? [];

        if (!is_array($children) || $children === []) {
            return '';
        }

        $this->depth++;

        try {
            return $this->renderTree($children);
        } finally {
            $this->depth--;
        }
    }

    /**
     * @param array<string, mixed> $node
     */
    private function renderNode(array $node): string
    {
        $type = isset($node['type']) && is_string($node['type']) ? $node['type'] : '';
        $definition = $type !== '' ? $this->registry->getDefinition($type) : null;

        // Unknown component types are skipped (registry is the whitelist).
        if ($definition === null) {
            return '';
        }

        // Visibility flag (set in the editor). Hidden nodes are omitted entirely on the
        // live storefront; in edit mode they still render so they can be selected/unhidden,
        // tagged data-nebula-hidden for the preview's muted styling.
        $hidden = isset($node['is_visible']) && $node['is_visible'] === false;
        if ($hidden && !$this->editMode) {
            return '';
        }

        $template = $definition->getTemplate()
            ?: 'Nebula_CmsFrontend::component/' . $type . '.phtml';

        // Dynamic components may declare a block class (a Template subclass) for PHP logic;
        // everything else uses the generic Template block.
        $blockClass = $definition->getBlock() ?: Template::class;

        /** @var Template $block */
        $block = $this->layout->createBlock($blockClass);
        $block->setTemplate($template);
        $block->setData('node', $node);
        $block->setData('renderer', $this);

        // Expose the ViewModel registry to every component template as $viewModels, so a
        // component can pull a module's existing ViewModel directly
        // ($viewModels->require(SomeViewModel::class)) instead of needing a Block adapter class.
        $block->assign('viewModels', $this->viewModels);

        $html = $block->toHtml();

        if ($this->editMode && isset($node['uid']) && is_string($node['uid'])) {
            $html = $this->tagRoot($html, $node['uid'], $hidden, $type);
        }

        return $html;
    }

    /**
     * Inject data-nebula-uid (and, for hidden nodes in edit mode, data-nebula-hidden) into the
     * ROOT element of a node's rendered HTML. Data attributes only — never a style or class — so a
     * component root that already carries those is not corrupted.
     *
     * THE ROOT IS NOT ALWAYS THE FIRST TAG, which is what this used to assume. The regex matched
     * the first `<tag` anywhere in the output, so a template opening with an HTML comment tagged
     * whatever element came after it — and that element is not the node. Click-to-select then picks
     * the wrong thing, or nothing, and says nothing either way.
     *
     * Reachable rather than theoretical: `html.phtml` emits the author's raw markup with no wrapper
     * of its own, and EVERY legacy page decodes into exactly one `html` node. Content opening with a
     * comment is ordinary. Content with no element at all — a block holding one line of text —
     * cannot be tagged by any amount of care here, so it is marked rather than guessed at.
     *
     * @param string $html
     * @param string $uid
     * @param bool $hidden
     * @param string $type
     *
     * @return string
     */
    private function tagRoot(string $html, string $uid, bool $hidden = false, string $type = ''): string
    {
        $attr = ' data-nebula-uid="' . htmlspecialchars($uid, ENT_QUOTES, 'UTF-8') . '"';

        if ($hidden) {
            $attr .= ' data-nebula-hidden="1"';
        }

        $offset = $this->rootElementOffset($html);

        if ($offset === null) {
            // Nothing here is an element, so there is nothing to hang the uid on. Say so in the
            // markup rather than tagging something in the middle of the content: an editor that
            // selects the wrong node on click is worse than one that does not respond, and a
            // developer looking at why can now see the reason. Edit mode only — it never reaches a
            // storefront page.
            return '<!-- nebula: ' . htmlspecialchars($type, ENT_QUOTES, 'UTF-8')
                . ' has no root element, so it cannot be selected in the preview -->' . $html;
        }

        $tagged = preg_replace(
            '/<([a-zA-Z][\w-]*)(\s|>|\/)/',
            '<$1' . $attr . '$2',
            substr($html, $offset),
            1
        );

        return substr($html, 0, $offset) . $tagged;
    }

    /**
     * Where the node's own root element starts — skipping leading whitespace and comments — or null
     * when the output holds no element at all.
     *
     * Deliberately not an HTML parser. It answers one question, "does this output open with an
     * element, and where", and anything more would be pretending to understand markup it does not
     * own.
     *
     * @param string $html
     *
     * @return int|null
     */
    private function rootElementOffset(string $html): ?int
    {
        $offset = 0;
        $length = strlen($html);

        while ($offset < $length) {
            if (ctype_space($html[$offset])) {
                $offset++;
                continue;
            }

            if (substr($html, $offset, 4) === '<!--') {
                $end = strpos($html, '-->', $offset);

                if ($end === false) {
                    return null; // an unterminated comment swallows the rest of the output
                }

                $offset = $end + 3;
                continue;
            }

            // The first thing that is neither whitespace nor a comment decides it.
            return preg_match('/^<[a-zA-Z][\w-]*(\s|>|\/)/', substr($html, $offset, 64)) === 1
                ? $offset
                : null;
        }

        return null;
    }
}
