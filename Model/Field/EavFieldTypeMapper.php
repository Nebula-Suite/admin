<?php

declare(strict_types=1);

namespace Nebula\Form\Model\Field;

use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;

/**
 * Maps an EAV attribute (plus any form-definition overrides) to the Nebula
 * field type name used for rendering.
 *
 * Pulled out of {@see \Nebula\Form\Block\EavForm::getFieldType()} so the
 * mapping table isn't re-declared in the block.
 */
class EavFieldTypeMapper
{
    /**
     * The mapping used when `di.xml` supplies none. Kept here rather than only in XML so the class
     * is usable standalone (and unit-testable without a container), but every entry is overridable
     * and the map is open: a module adding an EAV input type contributes one `<item>` instead of
     * editing a `match()` in this package, which is the acceptance rule the review asked for.
     *
     * @var array<string, string>
     */
    private const DEFAULT_MAP = [
        'text' => 'text',
        'textarea' => 'textarea',
        'select' => 'select',
        'multiselect' => 'multiselect',
        'boolean' => 'toggle',
        'date' => 'date',
        'datetime' => 'date',
        'price' => 'number',
        'weight' => 'number',
        'media_image' => 'image',
        'gallery' => 'skip',
        'hidden' => 'hidden',
    ];

    /** Nebula field type for an input this map does not know. */
    private const FALLBACK = 'text';

    /**
     * @param array<string, string> $frontendInputMap EAV `frontend_input` => Nebula field type.
     *        Merged over {@see self::DEFAULT_MAP}, so a module may add an input type or change how
     *        an existing one renders without this class knowing the module exists.
     */
    public function __construct(
        private readonly array $frontendInputMap = []
    ) {
    }

    /**
     * @param array<string, mixed> $overrides
     */
    public function map(AbstractAttribute $attribute, array $overrides = []): string
    {
        if (!empty($overrides['type'])) {
            return (string) $overrides['type'];
        }

        $map = $this->frontendInputMap + self::DEFAULT_MAP;

        return $map[(string) $attribute->getFrontendInput()] ?? self::FALLBACK;
    }

    /**
     * Normalised source-options for a single attribute; returns empty when the
     * attribute has no source or its source raised.
     *
     * @return array<int, array{value: string, label: string}>
     */
    public function getOptions(AbstractAttribute $attribute): array
    {
        try {
            $source = $attribute->getSource();
        } catch (\Throwable) {
            // Misconfigured source_model (e.g. pointing at the abstract
            // `Magento\Eav\Model\Entity\Attribute\Source\Config` base class
            // instead of a virtualType) will throw a TypeError at DI time.
            // One bad attribute must not kill the whole form render.
            return [];
        }

        if ($source === null) {
            return [];
        }

        try {
            return $source->getAllOptions();
        } catch (\Throwable) {
            return [];
        }
    }
}
