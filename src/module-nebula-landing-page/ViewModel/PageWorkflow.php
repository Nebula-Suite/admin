<?php

declare(strict_types=1);

namespace Nebula\LandingPage\ViewModel;

use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * The setup workflow shown beside the tabbed edit form, and how far this page has got through it.
 *
 * The steps are the tabs, in the order a page is actually built: name it, write it, decide what it
 * lists, link it, describe it to search engines, then schedule it. A merchant reading six tab labels
 * learns the names; reading this learns the order and what each one is for.
 *
 * State is derived from the form data the page already has, so the panel is a progress indicator
 * rather than a leaflet. It reads nothing from the database: `entity_data` is what the form was
 * given, which is the same thing the merchant is looking at.
 *
 * Two of the six steps are OPTIONAL and say so rather than reading as incomplete. A page with no
 * hub and no campaign window is a finished page, and a checklist that nags about a deliberate
 * choice teaches merchants to ignore it.
 */
class PageWorkflow implements ArgumentInterface
{
    public const STATE_DONE = 'done';
    public const STATE_TODO = 'todo';
    public const STATE_OPTIONAL = 'optional';

    /**
     * @param array<string, mixed> $entityData
     * `tab_id` is the layout node id of the tab that owns the step, so the panel can send the
     * merchant there. Deliberately not an index: a position breaks when a tab is inserted, and the
     * visible label breaks under translation. It is only meaningful against the tabbed definition;
     * the classic form has no tabs and the panel is not placed there.
     *
     * @return array<int, array{
     *     key: string, tab_id: string, title: string, tab: string, hint: string,
     *     state: string, optional: bool
     * }>
     */
    public function getSteps(array $entityData): array
    {
        return [
            [
                'key' => 'general',
                'tab_id' => 'general_tab',
                'title' => (string) __('Name and publish it'),
                'tab' => (string) __('General'),
                'hint' => (string) __(
                    'A name for the admin, the heading shoppers see, the URL it lives at, and which store views see it.'
                ),
                'optional' => false,
                'state' => $this->state(
                    $this->filled($entityData, 'title')
                    && $this->filled($entityData, 'url_key')
                    && $this->filled($entityData, 'store_id')
                ),
            ],
            [
                'key' => 'content',
                'tab_id' => 'content_tab',
                'title' => (string) __('Say something'),
                'tab' => (string) __('Content'),
                'hint' => (string) __('The copy a shopper reads above the products.'),
                'optional' => false,
                'state' => $this->state($this->filled($entityData, 'content')),
            ],
            [
                'key' => 'products',
                'tab_id' => 'products_tab',
                'title' => (string) __('Choose the products'),
                'tab' => (string) __('Products'),
                'hint' => (string) __('Pick them by hand, or let a rule keep the list current.'),
                'optional' => false,
                'state' => $this->state(
                    $this->filled($entityData, 'sku_list')
                    || $this->hasRule($entityData)
                ),
            ],
            [
                'key' => 'hub',
                'tab_id' => 'hub_tab',
                'title' => (string) __('Link it to the others'),
                'tab' => (string) __('Hub'),
                'hint' => (string) __('Optional. List other landing pages here and this becomes their hub.'),
                'optional' => true,
                'state' => $this->optionalState($this->filled($entityData, 'hub_page_ids')),
            ],
            [
                'key' => 'seo',
                'tab_id' => 'seo_tab',
                'title' => (string) __('Write the search result'),
                'tab' => (string) __('Search Engines'),
                'hint' => (string) __('The title and description Google shows. The preview updates as you type.'),
                'optional' => false,
                'state' => $this->state(
                    $this->filled($entityData, 'meta_title')
                    && $this->filled($entityData, 'meta_description')
                ),
            ],
            [
                'key' => 'schedule',
                'tab_id' => 'schedule_tab',
                'title' => (string) __('Give it an end date'),
                'tab' => (string) __('Campaign Window'),
                'hint' => (string) __('Optional. Past the end date the URL stops resolving on its own.'),
                'optional' => true,
                'state' => $this->optionalState(
                    $this->filled($entityData, 'active_from')
                    || $this->filled($entityData, 'active_to')
                ),
            ],
        ];
    }

    /**
     * How many of the essential steps are done, for the panel's summary line.
     *
     * Counted on the step's own `optional` flag and NOT on its state. Filtering by state instead
     * looked equivalent and was not: an optional step that has been used reports STATE_DONE, so a
     * page with a hub counted six essentials where a page without one counted four, and the
     * denominator moved as the merchant worked.
     *
     * @param array<int, array{state: string, optional: bool}> $steps
     * @return array{done: int, total: int}
     */
    public function getProgress(array $steps): array
    {
        $required = array_filter($steps, static fn (array $s): bool => $s['optional'] === false);
        $done = array_filter($required, static fn (array $s): bool => $s['state'] === self::STATE_DONE);

        return ['done' => count($done), 'total' => count($required)];
    }

    private function state(bool $done): string
    {
        return $done ? self::STATE_DONE : self::STATE_TODO;
    }

    private function optionalState(bool $done): string
    {
        return $done ? self::STATE_DONE : self::STATE_OPTIONAL;
    }

    /**
     * Pro's rule lives in the form data as a serialised condition tree. An empty tree is what an
     * untouched rule editor posts, so it must not count as a decision the merchant made.
     *
     * @param array<string, mixed> $entityData
     */
    private function hasRule(array $entityData): bool
    {
        $raw = trim((string) ($entityData['conditions_serialized'] ?? ''));

        if ($raw === '' || $raw === '[]' || $raw === '{}') {
            return false;
        }

        return str_contains($raw, 'conditions');
    }

    /** @param array<string, mixed> $entityData */
    private function filled(array $entityData, string $key): bool
    {
        $value = $entityData[$key] ?? null;

        if (is_array($value)) {
            return $value !== [];
        }

        return trim((string) $value) !== '';
    }
}
