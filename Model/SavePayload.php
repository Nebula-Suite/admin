<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Phrase;
use Nebula\ProductLabel\Api\V1\Data\LabelInterface;

/**
 * Turns the label form's POST into what the entity may accept, and refuses what it may not.
 *
 * Columns and relations read absence in opposite directions, as on the landing page form. A column
 * missing from the post is left as stored: a field `disabledWhen` switched off posts nothing, and the
 * image of a label switched to text must survive that. A relation missing from the post is empty:
 * an emptied multiselect posts no key at all, and that is exactly the save that has to clear it.
 */
class SavePayload
{
    /** Timestamp columns reject "", which is what an untouched date input posts. */
    private const NULLABLE_DATES = [
        LabelInterface::ACTIVE_FROM => 'Show From',
        LabelInterface::ACTIVE_TO => 'Show Until',
    ];

    public function __construct(
        private readonly StoreTime $storeTime,
        private readonly LabelImage $labelImage,
        private readonly SourcePool $sourcePool,
        private readonly PositionPool $positionPool
    ) {
    }

    /**
     * Write the posted form onto the label through its typed setters.
     *
     * @param LabelInterface $label
     * @param array<string, mixed> $post
     * @return void
     * @throws LocalizedException when a value is refused
     */
    public function applyTo(LabelInterface $label, array $post): void
    {
        $storeIds = $this->idList($post, 'store_id');
        if ($storeIds === []) {
            throw new LocalizedException(new Phrase('Select at least one store view.'));
        }

        $surfaces = $this->surfaces($post);
        if ($surfaces === []) {
            throw new LocalizedException(new Phrase('Select at least one place to show the label.'));
        }

        if (array_key_exists(LabelInterface::NAME, $post)) {
            $name = trim((string) $post[LabelInterface::NAME]);
            if ($name === '') {
                throw new LocalizedException(new Phrase('Enter a name for the label.'));
            }
            $label->setName($name);
        }
        if (array_key_exists(LabelInterface::IS_ACTIVE, $post)) {
            $label->setIsActive((bool) $post[LabelInterface::IS_ACTIVE]);
        }
        if (array_key_exists(LabelInterface::TYPE, $post)) {
            $label->setType($this->oneOf($post[LabelInterface::TYPE], LabelInterface::TYPES, 'Label Type'));
        }
        if (array_key_exists(LabelInterface::TEXT, $post)) {
            $text = trim((string) $post[LabelInterface::TEXT]);
            $label->setText($text === '' ? null : $text);
        }
        if (array_key_exists(LabelInterface::IMAGE, $post)) {
            $label->setImage($this->labelImage->fromPost($post[LabelInterface::IMAGE], $label->getImage()));
        }
        if (array_key_exists(LabelInterface::TONE, $post)) {
            $label->setTone($this->oneOf($post[LabelInterface::TONE], Tone::names(), 'Colour'));
        }
        if (array_key_exists(LabelInterface::SHAPE, $post)) {
            $label->setShape($this->oneOf($post[LabelInterface::SHAPE], LabelInterface::SHAPES, 'Shape'));
        }
        if (array_key_exists(LabelInterface::POSITION, $post)) {
            $label->setPosition($this->oneOf($post[LabelInterface::POSITION], $this->positionPool->codes(), 'Position'));
        }
        if (array_key_exists(LabelInterface::PRIORITY, $post)) {
            $label->setPriority((int) $post[LabelInterface::PRIORITY]);
        }
        if (array_key_exists(LabelInterface::SOURCE, $post)) {
            $label->setSource($this->oneOf($post[LabelInterface::SOURCE], $this->sourcePool->codes(), 'Show the Label On'));
        }
        if (array_key_exists(LabelInterface::SALE_MIN_PERCENT, $post)) {
            $percent = (int) $post[LabelInterface::SALE_MIN_PERCENT];
            if ($percent < 0 || $percent > 100) {
                throw new LocalizedException(new Phrase('The minimum discount must be between 0 and 100 percent.'));
            }
            $label->setSaleMinPercent($percent);
        }
        foreach (self::NULLABLE_DATES as $key => $fieldLabel) {
            if (!array_key_exists($key, $post)) {
                continue;
            }
            $value = trim((string) $post[$key]);
            $utc = $value === '' ? null : $this->storeTime->toUtc($value, $fieldLabel, $storeIds);
            $key === LabelInterface::ACTIVE_FROM ? $label->setActiveFrom($utc) : $label->setActiveTo($utc);
        }

        if (
            $label->getActiveFrom() !== null && $label->getActiveTo() !== null
            && $label->getActiveFrom() > $label->getActiveTo()
        ) {
            throw new LocalizedException(new Phrase('Show Until must be after Show From.'));
        }
        if ($label->getType() === LabelInterface::TYPE_IMAGE && $label->getImage() === null) {
            throw new LocalizedException(new Phrase('Upload an image for an image label.'));
        }
        if ($label->getType() === LabelInterface::TYPE_TEXT && trim((string) $label->getText()) === '') {
            throw new LocalizedException(new Phrase('Enter the text of the label.'));
        }

        $label->setStoreIds($storeIds);
        $label->setSurfaces($surfaces);
        $label->setCustomerGroupIds($this->idList($post, LabelInterface::CUSTOMER_GROUP_IDS));
        $label->setProductIds($this->productIds($post));
    }

    /**
     * Products picked for a manual label. The picker posts one comma separated value, so a label
     * on thousands of products is one input rather than thousands that max_input_vars would cut.
     *
     * @param array<string, mixed> $post
     * @return int[]
     */
    public function productIds(array $post): array
    {
        $value = $post[LabelInterface::PRODUCT_IDS] ?? '';
        $parts = is_array($value) ? $value : explode(',', (string) $value);
        $ids = array_map('intval', array_map('trim', array_map('strval', $parts)));

        return array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));
    }

    /**
     * Where the label shows, from one toggle per place.
     *
     * @param array<string, mixed> $post
     * @return string[]
     */
    private function surfaces(array $post): array
    {
        $surfaces = [];
        foreach (LabelInterface::SURFACES_ALL as $surface) {
            if (!empty($post['surface_' . $surface])) {
                $surfaces[] = $surface;
            }
        }

        return $surfaces;
    }

    /**
     * Ids from a multiselect. Zero is kept: it is "all store views" and the NOT LOGGED IN group.
     *
     * @param array<string, mixed> $post
     * @param string $key
     * @return int[]
     */
    private function idList(array $post, string $key): array
    {
        if (!array_key_exists($key, $post)) {
            return [];
        }

        $value = $post[$key];
        $list = is_array($value) ? $value : explode(',', (string) $value);
        $ids = [];
        foreach ($list as $item) {
            $item = trim((string) $item);
            if ($item !== '' && ctype_digit($item)) {
                $ids[] = (int) $item;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param mixed $value
     * @param string[] $allowed
     * @param string $fieldLabel
     * @return string
     * @throws LocalizedException
     */
    private function oneOf(mixed $value, array $allowed, string $fieldLabel): string
    {
        $value = (string) $value;
        if (!in_array($value, $allowed, true)) {
            throw new LocalizedException(new Phrase('%1 has a value this form does not offer.', [$fieldLabel]));
        }

        return $value;
    }
}
