<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Plugin;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\View\Layout\Element as LayoutElement;
use Magento\Framework\View\Layout\Reader\Context as ReaderContext;
use Magento\Framework\View\Layout\Reader\UiComponent as UiComponentReader;
use Magento\Framework\View\Layout\ScheduledStructure;
use Psr\Log\LoggerInterface;
use Nebula\Component\Api\V1\DefinitionResolverInterface;
use Nebula\UiBridge\Cache\Type\UiBridge as UiBridgeCache;
use Nebula\UiBridge\Exception\ExpectedConversionFailureInterface;

/**
 * Around plugin on \Magento\Framework\View\Layout\Reader\UiComponent::interpret.
 *
 * The Reader phase runs BEFORE \Magento\Framework\View\Layout\GeneratorPool::process
 * builds the nested layout structure, so rewriting the scheduled entry here
 * actually makes it into the rendered tree. (Plugging at the Generator phase
 * is too late — the structure is already built and additions are ignored.)
 *
 * For every <uiComponent name="X"/> the bridge:
 *   1. lets the original interpret($currentElement) run via $proceed so the
 *      element gets scheduled in its parent and any nested layout elements
 *      from the UI config are recursively interpreted normally
 *   2. resolves canonical JSON or converts the merged UI Component through the
 *      same definition resolver used by data, export and action endpoints
 *   3. if a definition is produced, overwrites the scheduled entry's type
 *      from uiComponent to block, pointing at \Nebula\Grid\Block\Grid
 *      with its identifier resolved again at render time
 *
 * If definition resolution fails (logged), the scheduled entry is replaced
 * with a \Nebula\UiBridge\Block\TransformFailure block that displays
 * the failure reason. The legacy KnockoutJS generator is NOT used as fallback.
 */
class UiComponentDispatcher
{
    private const FEATURE_FLAG = 'nebula/ui_bridge/enabled';
    private const NOTICE_KEY_PREFIX = 'nebula_ui_bridge_skip_';
    private ?string $lastFailureReason = null;

    /** @var array<string, true> */
    private array $noticed = [];

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly DefinitionResolverInterface $definitionResolver,
        private readonly \Nebula\UiBridge\Engine\DefinitionInspector $definitionInspector,
        private readonly LoggerInterface $logger,
        private readonly \Nebula\Core\Api\V1\AdminThemeStateInterface $themeState,
        private readonly UiBridgeCache $cache
    ) {
    }

    /**
     * @param \Magento\Framework\View\Layout\Reader\UiComponent $subject
     * @param callable $proceed
     * @param \Magento\Framework\View\Layout\Reader\Context $readerContext
     * @param \Magento\Framework\View\Layout\Element $currentElement
     * @return \Magento\Framework\View\Layout\Reader\UiComponent
     */
    public function aroundInterpret(
        UiComponentReader $subject,
        callable $proceed,
        ReaderContext $readerContext,
        \Magento\Framework\View\Layout\Element $currentElement
    ): UiComponentReader {
        if (!$this->themeState->isNebulaRendering() || !$this->scopeConfig->isSetFlag(self::FEATURE_FLAG)) {
            $proceed($readerContext, $currentElement);
            return $subject;
        }

        $name = (string) $currentElement->getAttribute('name');
        if ($name === '') {
            $proceed($readerContext, $currentElement);
            return $subject;
        }

        // Let original interpret schedule the element + recurse into nested
        // layout elements from the UI config first. We then overwrite the
        // schedule entry from uiComponent → block.
        $proceed($readerContext, $currentElement);

        $this->lastFailureReason = null;
        $definition = $this->resolveDefinition($name);
        if ($definition === null) {
            // Bridge couldn't produce a definition. Without knockout/requirejs
            // the legacy generator crashes on registry-dependent code paths
            // (e.g. SaveButton expects a loaded entity in the registry). Swap
            // the schedule entry for a TransformFailure block that prints why.
            $this->replaceWithFailureBlock(
                $readerContext->getScheduledStructure(),
                $name,
                $this->lastFailureReason ?? 'No specific reason captured.'
            );
            return $subject;
        }

        if (
            $this->definitionInspector->isFieldlessForm($definition)
            || $this->definitionInspector->isColumnlessGrid($definition)
        ) {
            // A component holding nothing Nebula can render. Core's release_notification is two
            // <modal>s of text and buttons and came out as an empty form on the dashboard;
            // PageBuilder's pagebuilder_modal_form and pagebuilder_stage_template are editor modals
            // and came out as two empty grids under every product page. $proceed above already
            // scheduled the stock component, so leave that in place.
            return $subject;
        }

        $this->replaceWithNebulaGrid($readerContext->getScheduledStructure(), $name, $definition);
        return $subject;
    }

    private function replaceWithFailureBlock(
        ScheduledStructure $structure,
        string $name,
        string $reason
    ): void {
        $blockData = [
            'attributes' => [
                'class' => \Nebula\UiBridge\Block\TransformFailure::class,
                'template' => '',
                'group' => '',
                'display' => '',
                'ttl' => '',
                'visibilityConditions' => [],
            ],
            'arguments' => [
                'component_name' => $name,
                'reason' => $reason,
            ],
            'actions' => [],
        ];

        // Magento's method returns scheduled data despite its legacy @return null annotation.
        /** @var array<string, mixed>|null $original */
        $original = $structure->getStructureElementData($name);
        $attributes = $blockData['attributes'];
        $blockData['attributes'] = array_replace($attributes, $original['attributes'] ?? [], [
            'class' => $attributes['class'], 'template' => $attributes['template'],
        ]);
        $blockData['attributes']['visibilityConditions'] = $original['attributes']['visibilityConditions'] ?? [];
        $blockData['arguments'] = array_replace($original['arguments'] ?? [], $blockData['arguments']);
        // Magento caches this scheduled structure. Prepared values/URLs must stay request-local.
        unset($blockData['arguments']['inline_definition']);

        $row = $structure->getStructureElement($name);
        if (\is_array($row) && isset($row[0])) {
            $row[0] = LayoutElement::TYPE_BLOCK;
            $structure->setStructureElement($name, $row);
        }
        $structure->setStructureElementData($name, $blockData);
    }

    /**
     * Resolve through the shared definition lookup. Returns the Nebula definition
     * array, or null if the bridge can't produce one.
     *
     * @return array<string, mixed>|null
     */
    private function resolveDefinition(string $name): ?array
    {
        foreach (['grid', 'form'] as $type) {
            try {
                $definition = $this->definitionResolver->resolve($type, $name);
                if ($definition !== []) {
                    return $definition;
                }
            } catch (ExpectedConversionFailureInterface $e) {
                $this->lastFailureReason = $e->getMessage();
                $this->noticeOnce($name, $e->getMessage());
            } catch (\Throwable $e) {
                $this->lastFailureReason = $e->getMessage();
                $this->logger->error('Nebula UI component resolution failed.', ['component' => $name, 'exception' => $e]);
            }
        }
        return null;
    }

    /**
     * Logs the skip notice once per component until the nebula_ui_bridge cache is cleaned.
     */
    private function noticeOnce(string $name, string $reason): void
    {
        $key = self::NOTICE_KEY_PREFIX . sha1($name);
        if (isset($this->noticed[$key]) || $this->cache->load($key)) {
            return;
        }
        $this->noticed[$key] = true;
        $this->cache->save('1', $key);
        $this->logger->debug('Nebula UI component not converted.', ['component' => $name, 'reason' => $reason]);
    }

    /**
     * Overwrite the scheduled entry for the named element so it renders as a
     * NebulaGrid\Block\Grid with its identifier resolved again at render time.
     *
     * Implementation note: ScheduledStructure has two internal maps relevant
     * here. setStructureElement($name, $row) updates the parent-tree row whose
     * index 0 is the type. setStructureElementData($name, $data) updates the
     * data map. Crucially, GeneratorPool::buildStructure() rebuilds
     * $scheduledElements from the structure-tree's type — so calling
     * setElement() at Reader phase is silently overwritten. The actual fix is
     * to mutate the structure-tree row's type from 'uiComponent' to 'block'.
     *
     * @param array<string, mixed> $definition
     */
    private function replaceWithNebulaGrid(
        ScheduledStructure $structure,
        string $name,
        array $definition
    ): void {
        // Pick the right Nebula block by definition shape:
        //   form definitions carry 'fieldsets' (or top-level 'layout')
        //   grid definitions carry 'columns'
        $isForm = isset($definition['fieldsets'])
            || isset($definition['layout'])
            || ($definition['type'] ?? '') === 'form';

        if ($isForm) {
            $blockClass = \Nebula\Form\Block\Form::class;
            $idArgument = 'form_id';
        } else {
            $blockClass = \Nebula\Grid\Block\Grid::class;
            $idArgument = 'grid_id';
        }

        $blockData = [
            'attributes' => [
                'class' => $blockClass,
                'template' => '',
                'group' => '',
                'display' => '',
                'ttl' => '',
                'visibilityConditions' => [],
            ],
            'arguments' => [
                $idArgument => $definition['id'] ?? $name,
            ],
            'actions' => [],
        ];

        // Magento's method returns scheduled data despite its legacy @return null annotation.
        /** @var array<string, mixed>|null $original */
        $original = $structure->getStructureElementData($name);
        $attributes = $blockData['attributes'];
        $blockData['attributes'] = array_replace($attributes, $original['attributes'] ?? [], [
            'class' => $attributes['class'], 'template' => $attributes['template'],
        ]);
        $blockData['attributes']['visibilityConditions'] = $original['attributes']['visibilityConditions'] ?? [];
        $blockData['arguments'] = array_replace($original['arguments'] ?? [], $blockData['arguments']);
        // Magento caches this scheduled structure. Prepared values/URLs must stay request-local.
        unset($blockData['arguments']['inline_definition']);

        $row = $structure->getStructureElement($name);
        if (\is_array($row) && isset($row[0])) {
            $row[0] = LayoutElement::TYPE_BLOCK; // [type, alias, parentName, siblingName, isAfter]
            $structure->setStructureElement($name, $row);
        }
        $structure->setStructureElementData($name, $blockData);
    }
}
