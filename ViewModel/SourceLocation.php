<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel;

use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * The country/region pair on the inventory source form.
 *
 * A thin pass-through over {@see CountryRegionOptions}: the snippet template
 * asks its own ViewModel for what it needs rather than reaching for a shared
 * one, so the binding in `SnippetViewModelRegistry` stays one snippet to one
 * class and the shared list can grow a third consumer without either template
 * changing.
 */
class SourceLocation implements ArgumentInterface
{
    public function __construct(
        private readonly CountryRegionOptions $countryRegionOptions
    ) {
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public function getCountryOptions(): array
    {
        return $this->countryRegionOptions->getCountryOptions();
    }

    /**
     * @return array<string, array<string, string>>
     */
    public function getRegionMap(): array
    {
        return $this->countryRegionOptions->getRegionMap();
    }
}
