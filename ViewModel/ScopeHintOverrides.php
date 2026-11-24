<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * What the config overrides popover (AvS_ScopeHint) lists, grouped by value.
 *
 * The extension hands over one entry per store view, so six views on the same value would print the same
 * value six times. Here there is one group per distinct value, with the scopes that hold it as its members.
 * The extension only reports scopes whose value differs from their parent (website, then default); views
 * that inherit are not in the list, and a store view that merely repeats its own website's override is
 * dropped here as well.
 *
 * @phpstan-type Item array{type: string, id: int, code: string, name: string, website: string}
 * @phpstan-type Group array{display: string, items: list<Item>, websites: list<string>}
 */
class ScopeHintOverrides implements ArgumentInterface
{
    public const TYPE_WEBSITE = 'websites';
    public const TYPE_STORE = 'stores';
    private const PANEL_PREFIX = 'scopehint-panel-';

    public function __construct(
        private readonly StoreManagerInterface $storeManager,
        private readonly UrlInterface $url,
        private readonly RequestInterface $request
    ) {
    }

    /**
     * Link that opens the current config section at the item's scope and scrolls to the field row.
     *
     * @param Item $item
     * @param string $panelId The popover panel id, `scopehint-panel-` plus the field's html id
     */
    public function editUrl(array $item, string $panelId): string
    {
        $scopeParam = $item['type'] === self::TYPE_WEBSITE ? 'website' : 'store';
        $url = $this->url->getUrl('adminhtml/system_config/edit', [
            'section' => (string) $this->request->getParam('section'),
            $scopeParam => $item['id'],
        ]);
        $fieldId = str_starts_with($panelId, self::PANEL_PREFIX) ? substr($panelId, strlen(self::PANEL_PREFIX)) : '';

        return $fieldId === '' ? $url : $url . '#row_' . $fieldId;
    }

    /**
     * One group per distinct raw value, the largest group first.
     *
     * @param iterable<object> $overrides AvS\ScopeHint ScopeOverrideInterface entries
     * @return list<Group>
     */
    public function group(iterable $overrides): array
    {
        $names = $this->websiteNames();
        $list = is_array($overrides) ? $overrides : iterator_to_array($overrides, false);

        $websiteValues = [];
        foreach ($list as $override) {
            if ($override->getScopeType() === self::TYPE_WEBSITE) {
                $websiteValues[$override->getScopeCode()] = $this->key($override->getRawValue());
            }
        }

        /** @var array<string, string> $displays */
        $displays = [];
        /** @var array<string, list<Item>> $items */
        $items = [];
        /** @var array<string, list<string>> $sites */
        $sites = [];
        foreach ($list as $override) {
            $key = $this->key($override->getRawValue());
            $isStore = $override->getScopeType() === self::TYPE_STORE;
            $websiteCode = $override->getWebsiteCode();
            if ($isStore && ($websiteValues[$websiteCode] ?? null) === $key) {
                continue;
            }

            $website = $names[$websiteCode] ?? $websiteCode;
            $displays[$key] ??= $override->getDisplayValue();
            $items[$key][] = [
                'type' => $isStore ? self::TYPE_STORE : self::TYPE_WEBSITE,
                'id' => $override->getScopeId(),
                'code' => $override->getScopeCode(),
                'name' => $override->getScopeName(),
                'website' => $website,
            ];
            if (!in_array($website, $sites[$key] ?? [], true)) {
                $sites[$key][] = $website;
            }
        }

        $groups = [];
        foreach ($displays as $key => $display) {
            $groups[] = ['display' => $display, 'items' => $items[$key], 'websites' => $sites[$key]];
        }
        usort($groups, static fn (array $a, array $b): int => count($b['items']) <=> count($a['items']));

        return $groups;
    }

    /**
     * Total scopes across the groups.
     *
     * @param list<Group> $groups
     */
    public function countItems(array $groups): int
    {
        return array_sum(array_map(static fn (array $group): int => count($group['items']), $groups));
    }

    /**
     * Whether any listed scope is a website rather than a store view.
     *
     * @param list<Group> $groups
     */
    public function hasWebsiteScope(array $groups): bool
    {
        foreach ($groups as $group) {
            foreach ($group['items'] as $item) {
                if ($item['type'] === self::TYPE_WEBSITE) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Stable comparison key for a stored value, which is a string for most fields and an array for some.
     *
     * @param mixed $raw
     */
    private function key(mixed $raw): string
    {
        return is_scalar($raw) || $raw === null ? (string) $raw : (string) json_encode($raw);
    }

    /**
     * @return array<string, string> website code => name
     */
    private function websiteNames(): array
    {
        $names = [];
        foreach ($this->storeManager->getWebsites(true, true) as $code => $website) {
            $names[(string) $code] = (string) $website->getName();
        }

        return $names;
    }
}
