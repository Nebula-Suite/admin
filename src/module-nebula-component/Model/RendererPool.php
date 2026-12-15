<?php

declare(strict_types=1);

namespace Nebula\Component\Model;

use Nebula\Component\Api\V1\ColumnRendererInterface;
use Nebula\Component\Api\V1\FieldRendererInterface;

class RendererPool
{
    /**
     * @param \Nebula\Component\Api\V1\FieldRendererInterface[]  $fieldRenderers keyed by field type
     * @param \Nebula\Component\Api\V1\ColumnRendererInterface[] $columnRenderers keyed by column type
     * @param \Nebula\Component\Api\V1\ColumnRendererInterface|null $defaultColumnRenderer fallback when type is unknown
     */
    public function __construct(
        private readonly array $fieldRenderers = [],
        private readonly array $columnRenderers = [],
        private readonly ?ColumnRendererInterface $defaultColumnRenderer = null
    ) {
    }

    public function getFieldComponent(string $type): string
    {
        if (isset($this->fieldRenderers[$type])) {
            return $this->fieldRenderers[$type]->getComponentName();
        }

        return 'nebulaField_' . $type;
    }

    public function getColumnComponent(string $type): string
    {
        if (isset($this->columnRenderers[$type])) {
            return $this->columnRenderers[$type]->getComponentName();
        }

        return 'nebulaColumn_' . $type;
    }

    public function hasColumnRenderer(string $type): bool
    {
        return isset($this->columnRenderers[$type]);
    }

    /**
     * Resolve a column renderer for the given type, falling back to the
     * default renderer (text) when the type is unknown.
     */
    public function getColumnRenderer(string $type): ColumnRendererInterface
    {
        if (isset($this->columnRenderers[$type])) {
            return $this->columnRenderers[$type];
        }

        if ($this->defaultColumnRenderer !== null) {
            return $this->defaultColumnRenderer;
        }

        throw new \RuntimeException(sprintf(
            'No column renderer registered for type "%s" and no default renderer configured.',
            $type
        ));
    }

    public function getFieldRenderer(string $type): ?FieldRendererInterface
    {
        return $this->fieldRenderers[$type] ?? null;
    }

    /**
     * Template id for a registered field type, or '' when the type is not registered.
     *
     * This is the seam that makes `fieldRenderers` a live registry rather than the dead array it
     * had been since it was written. Nebula had two field-type registries: this one, which nothing
     * read, and `NebulaForm\Block\Form`'s `fieldTemplates`, which worked but is a constructor
     * argument on a block in a higher layer, so the engine could not see it and neither could
     * anything that was not a form. Returning '' rather than throwing keeps the caller's existing
     * "no override, use the built-in partial" contract.
     */
    public function getFieldTemplate(string $type): string
    {
        return isset($this->fieldRenderers[$type]) ? $this->fieldRenderers[$type]->getTemplate() : '';
    }

    public function getFieldRendererCount(): int
    {
        return count($this->fieldRenderers);
    }

    public function getColumnRendererCount(): int
    {
        return count($this->columnRenderers);
    }
}
