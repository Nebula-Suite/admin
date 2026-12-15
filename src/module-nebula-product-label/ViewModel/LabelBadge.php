<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\ViewModel;

use Magento\Framework\View\Element\Block\ArgumentInterface;
use Nebula\ProductLabel\Api\V1\Data\LabelInterface;
use Nebula\ProductLabel\Model\LabelImage;
use Nebula\ProductLabel\Model\PositionPool;
use Nebula\ProductLabel\Model\Tone;

/**
 * A label row as the admin draws it: the grid's badge cell and the placement cell.
 */
class LabelBadge implements ArgumentInterface
{
    private const SURFACES = [
        LabelInterface::SURFACE_LISTING => 'Product cards',
        LabelInterface::SURFACE_PDP => 'Product page',
        LabelInterface::SURFACE_CART => 'Cart',
        LabelInterface::SURFACE_MINICART => 'Mini cart',
        LabelInterface::SURFACE_CHECKOUT => 'Checkout',
    ];

    public function __construct(
        private readonly LabelImage $labelImage,
        private readonly PositionPool $positionPool
    ) {
    }

    /**
     * The badge's tone class, always one of the palette's.
     *
     * @param array<string, mixed> $row
     * @return string
     */
    public function toneClass(array $row): string
    {
        return 'nebula-product-label-badge--tone-' . Tone::resolve((string) ($row[LabelInterface::TONE] ?? ''));
    }

    /**
     * @param array<string, mixed> $row
     * @return string
     */
    public function shape(array $row): string
    {
        $shape = (string) ($row[LabelInterface::SHAPE] ?? '');

        return in_array($shape, LabelInterface::SHAPES, true) ? $shape : LabelInterface::SHAPE_PILL;
    }

    /**
     * The image URL of an image label, or null for a text label.
     *
     * @param array<string, mixed> $row
     * @return string|null
     */
    public function imageUrl(array $row): ?string
    {
        if (($row[LabelInterface::TYPE] ?? '') !== LabelInterface::TYPE_IMAGE) {
            return null;
        }

        return $this->labelImage->url((string) ($row[LabelInterface::IMAGE] ?? ''));
    }

    /**
     * The position and the places a label shows, in words.
     *
     * @param array<string, mixed> $row
     * @return array{corner: string, surfaces: string[]}
     */
    public function placement(array $row): array
    {
        $surfaces = array_intersect_key(
            self::SURFACES,
            array_flip(explode(',', (string) ($row[LabelInterface::SURFACES] ?? '')))
        );

        return [
            'corner' => (string) __($this->positionPool->label(
                $this->positionPool->resolve((string) ($row[LabelInterface::POSITION] ?? ''))
            )),
            'surfaces' => array_map(static fn (string $surface): string => (string) __($surface), array_values($surfaces)),
        ];
    }
}
