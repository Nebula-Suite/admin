<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Product;

use Magento\Catalog\Helper\Product\Edit\Action\Attribute as AttributeHelper;
use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;

/**
 * THE offered-attribute list for bulk attribute editing: what the form
 * renders and what the save accepts, from one filter.
 *
 * The first version had two lists — the block filtered what it rendered,
 * the controller intersected the POST against the raw helper collection —
 * and every difference between them was a hole: a crafted POST could
 * bulk-write media paths the form deliberately did not render, and
 * invisible system attributes (url_path, has_options, created_at, …)
 * rendered as editable fields because the visibility filter lived in the
 * per-entity path this screen bypasses. Both sides read this class now;
 * a filter added here holds at render AND at save.
 *
 * On top of core's own intersection rules (non-unique, in all selected
 * sets, apply_to, exclusion list — all in {@see AttributeHelper}):
 *
 * - `is_visible` must hold, mirroring the form engine's per-entity
 *   applicability check that the bulk screen cannot use.
 * - `media_image` / `gallery` are held out: the Nebula image field uploads
 *   through an entity-scoped endpoint that has no meaning for a selection,
 *   and a bare path string written to N products (the legacy screen's
 *   behaviour) mostly points at files those products do not have. Core's
 *   screen offers no image field either.
 *
 * `product_has_weight` is not an EAV row and never appears here; it rides
 * on the Weight row (see the save controller).
 */
class BulkOfferedAttributes
{
    /** @var array<string, AbstractAttribute>|null */
    private ?array $attributes = null;

    public function __construct(
        private readonly AttributeHelper $attributeHelper
    ) {
    }

    /**
     * @return array<string, AbstractAttribute> attribute code => attribute
     */
    public function all(): array
    {
        if ($this->attributes !== null) {
            return $this->attributes;
        }

        $this->attributes = [];
        foreach ($this->attributeHelper->getAttributes() as $attribute) {
            /** @var AbstractAttribute $attribute */
            $input = (string) $attribute->getFrontendInput();
            if ($input === 'media_image' || $input === 'gallery') {
                continue;
            }
            if (!$attribute->getData('is_visible')) {
                continue;
            }
            $this->attributes[(string) $attribute->getAttributeCode()] = $attribute;
        }

        return $this->attributes;
    }

    public function byCode(string $attributeCode): ?AbstractAttribute
    {
        return $this->all()[$attributeCode] ?? null;
    }
}
