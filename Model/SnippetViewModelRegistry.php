<?php

declare(strict_types=1);

namespace Nebula\Component\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Nebula\Component\Model\Registry\AbstractRegistry;

/**
 * DI-seeded lookup: snippet id → ViewModel.
 *
 * Lets snippet templates receive a typed ViewModel without the template having
 * to resolve it through ObjectManager. {@see \Nebula\Form\Model\Form\SectionRenderer}
 * and {@see \Nebula\Grid\Renderer\Column\SnippetRenderer} consult this
 * registry when rendering a snippet and inject the match into the template's
 * data bag under `view_model`.
 *
 * Bindings are CLASS NAMES, so a page pays only for the snippets it renders.
 * Binding objects makes the whole map a constructor argument of this registry,
 * and Magento resolves object items in a DI array when it builds the owning
 * type — so every admin page that rendered any snippet built every ViewModel in
 * the estate. That is a fatal, not a slow page, as soon as one of them depends
 * on a module the install has disabled: an install with MSI off could not open
 * a product or a customer, because `stock_sources` is bound here and its
 * ViewModel takes `GetStockSourceLinksInterface`, which has no preference when
 * `Magento_InventoryApi` is off.
 *
 * Register mappings per module in `etc/di.xml`:
 * <type name="Nebula\Component\Model\SnippetViewModelRegistry">
 *     <arguments>
 *         <argument name="viewModels" xsi:type="array">
 *             <item name="customer_cart" xsi:type="string">Nebula\Theme\ViewModel\CustomerCart</item>
 *         </argument>
 *     </arguments>
 * </type>
 */
class SnippetViewModelRegistry extends AbstractRegistry
{
    /**
     * Instances bound directly, rather than by class name.
     *
     * @var array<string, \Magento\Framework\View\Element\Block\ArgumentInterface>
     */
    private array $preResolved = [];

    /**
     * @param \Magento\Framework\ObjectManagerInterface $objectManager
     * @param array<string, string|\Magento\Framework\View\Element\Block\ArgumentInterface> $viewModels
     *        snippet id → ViewModel class name
     */
    public function __construct(
        ObjectManagerInterface $objectManager,
        array $viewModels = []
    ) {
        $classNames = [];

        foreach ($viewModels as $snippetId => $viewModel) {
            // An `xsi:type="object"` binding still works and still gets its
            // ViewModel, it just forfeits the laziness above. Kept because the
            // Pro packages bind into this map from repositories that upgrade on
            // their own schedule, and a binding that has not migrated yet should
            // render a stale-but-working snippet rather than take the page down.
            if ($viewModel instanceof ArgumentInterface) {
                $this->preResolved[$snippetId] = $viewModel;

                continue;
            }

            $classNames[$snippetId] = $viewModel;
        }

        parent::__construct($objectManager, $classNames);
    }

    public function get(string $snippetId): ?ArgumentInterface
    {
        if (isset($this->preResolved[$snippetId])) {
            return $this->preResolved[$snippetId];
        }

        if (!parent::has($snippetId)) {
            return null;
        }

        /** @var \Magento\Framework\View\Element\Block\ArgumentInterface $instance */
        $instance = $this->resolve($snippetId);

        return $instance;
    }

    public function has(string $snippetId): bool
    {
        return isset($this->preResolved[$snippetId]) || parent::has($snippetId);
    }

    protected function registryLabel(): string
    {
        return 'snippet view model';
    }

    protected function assertInstance(string $alias, string $className, object $instance): void
    {
        if (!$instance instanceof ArgumentInterface) {
            throw new LocalizedException(
                __(
                    'Snippet view model "%1" resolves to %2, which does not implement %3.',
                    $alias,
                    $className,
                    ArgumentInterface::class
                )
            );
        }
    }
}
