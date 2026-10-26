<?php

declare(strict_types=1);

namespace Nebula\Component\Model;

use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Lazy resolver that gives a Nebula component template direct access to any ViewModel
 * (a class implementing Magento\Framework\View\Element\Block\ArgumentInterface).
 *
 * Part of the FREE Nebula component contract (Nebula_Component), so a third-party
 * module that exposes its data layer as ordinary ViewModels — the same ones it already ships
 * for Hyvä CMS — can reuse them in its Nebula component templates with no per-component Block
 * adapter class and no dependency on the paid Nebula CMS package. The storefront renderer
 * assigns an instance into every component template's scope as `$viewModels`, so templates do:
 *
 *     $info = $viewModels->require(\Vendor\Module\ViewModel\Foo::class);
 *
 * Mirrors the Hyvä `$viewModels->require(...)` API. Depends only on Magento framework — never
 * on Hyvä, and never on the paid modules (this is the reverse-dependency-safe, free contract).
 *
 * Distinct from {@see SnippetViewModelRegistry}, which is a DI-seeded id→ViewModel map for admin
 * snippet rendering; this one resolves any ViewModel lazily by its class name.
 */
class ViewModelRegistry
{
    /** @var array<class-string<ArgumentInterface>, ArgumentInterface> */
    private array $instances = [];

    public function __construct(
        private readonly ObjectManagerInterface $objectManager
    ) {
    }

    /**
     * Resolve (and cache) a ViewModel by its class name. ViewModels are stateless services,
     * so a shared instance is returned via the object manager's `get()`.
     *
     * @template T of ArgumentInterface
     * @param class-string<T> $type
     * @return T
     */
    public function require(string $type): ArgumentInterface
    {
        if (!isset($this->instances[$type])) {
            $instance = $this->objectManager->get($type);

            if (!$instance instanceof ArgumentInterface) {
                throw new \InvalidArgumentException(sprintf(
                    'Nebula ViewModelRegistry can only resolve %s implementations; %s does not implement it.',
                    ArgumentInterface::class,
                    $type
                ));
            }

            $this->instances[$type] = $instance;
        }

        /** @var T $instance */
        $instance = $this->instances[$type];

        return $instance;
    }
}
