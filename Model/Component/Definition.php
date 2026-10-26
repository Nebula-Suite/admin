<?php

declare(strict_types=1);

namespace Nebula\Component\Model\Component;

/**
 * Typed accessor over one Nebula Content component definition.
 *
 * Wraps the decoded JSON from view/adminhtml/component/<name>.json (validated at
 * dev time by `nebula:lint` against component.schema.json).
 *
 * Part of the FREE Nebula component contract (Nebula_Component), so the storefront
 * rendering engine can resolve components without the paid Nebula CMS package.
 */
class Definition
{
    public function __construct(
        private readonly array $data
    ) {
    }

    public function getName(): string
    {
        return $this->data['name'] ?? '';
    }

    public function getLabel(): string
    {
        return $this->data['label'] ?? '';
    }

    public function getIcon(): string
    {
        return $this->data['icon'] ?? '';
    }

    public function getCategory(): string
    {
        return $this->data['category'] ?? 'general';
    }

    public function getSortOrder(): int
    {
        return (int) ($this->data['sortOrder'] ?? 999);
    }

    public function isContainer(): bool
    {
        return !empty($this->data['isContainer']);
    }

    public function isSystem(): bool
    {
        return !empty($this->data['isSystem']);
    }

    /**
     * @return array<string, mixed>
     */
    public function getParentRules(): array
    {
        return $this->data['parents'] ?? [];
    }

    /**
     * @return array<string, mixed>
     */
    public function getChildRules(): array
    {
        return $this->data['children'] ?? [];
    }

    /**
     * Storefront template in Module::component/<x>.phtml form, or null to resolve by convention.
     */
    public function getTemplate(): ?string
    {
        $template = $this->data['template'] ?? null;
        return is_string($template) && $template !== '' ? $template : null;
    }

    /**
     * Optional storefront block class (a Template subclass) used to render this component
     * — for dynamic components that need PHP logic (product slider, widget, address).
     * Null falls back to the generic Template block.
     */
    public function getBlock(): ?string
    {
        $block = $this->data['block'] ?? null;
        return is_string($block) && $block !== '' ? $block : null;
    }

    /**
     * All edit-panel field sections (content / design / advanced).
     *
     * @return array<string, array<string, mixed>>
     */
    public function getFields(): array
    {
        return $this->data['fields'] ?? [];
    }

    /**
     * @return array<string, mixed>
     */
    public function getContentFields(): array
    {
        return $this->getFields()['content'] ?? [];
    }

    /**
     * @return array<string, mixed>
     */
    public function getDesignFields(): array
    {
        return $this->getFields()['design'] ?? [];
    }

    /**
     * @return array<string, mixed>
     */
    public function getAdvancedFields(): array
    {
        return $this->getFields()['advanced'] ?? [];
    }

    /**
     * Field keys whose values are store-view translatable (the `translate: true` flag).
     *
     * @return array<int, string>
     */
    public function getTranslatableFieldKeys(): array
    {
        $keys = [];
        foreach ($this->getFields() as $section) {
            if (!is_array($section)) {
                continue;
            }
            foreach ($section as $fieldKey => $field) {
                if (is_array($field) && !empty($field['translate'])) {
                    $keys[] = (string) $fieldKey;
                }
            }
        }

        return $keys;
    }

    /**
     * Fields whose stored value points at another entity, as field key => {type, match, many}.
     *
     * Consumed by export and import to rewrite an id to a key that survives the move. A field
     * holding a directive string is deliberately absent here: its ids sit inside the directive.
     *
     * @return array<string, array{type: string, match: string, many?: bool}>
     */
    public function getReferences(): array
    {
        return $this->data['references'] ?? [];
    }

    /**
     * Default node data for a new instance.
     *
     * @return array<string, mixed>
     */
    public function getDefaults(): array
    {
        return $this->data['defaults'] ?? [];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->data;
    }
}
