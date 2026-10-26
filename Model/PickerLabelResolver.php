<?php

declare(strict_types=1);

namespace Nebula\Grid\Model;

use Nebula\Component\Model\Selection\SelectionSourceRegistry;

/**
 * The label a picker filter shows for the value it is already filtering on.
 *
 * A `filter: "picker"` column holds an id, and an id is not a filter an admin
 * can read. The source that searches also resolves, so the same seam that finds
 * "Men / Tops" can say that 12 *is* "Men / Tops" when the page comes back
 * filtered.
 *
 * Returns an empty string when the value resolves to nothing — a category
 * deleted while a saved view still points at it. The template turns that into a
 * visible "no longer listed", the same wording the select filter uses, rather
 * than a blank control that reads as no filter at all.
 */
class PickerLabelResolver
{
    /**
     * Row keys tried in order. `label` is the picker contract; `name` and
     * `title` are what sources written for other purposes already return, so a
     * column can point at one of those without a wrapper.
     *
     * @var list<string>
     */
    private const LABEL_KEYS = ['label', 'name', 'title'];

    /**
     * @param \Nebula\Component\Model\Selection\SelectionSourceRegistry $registry
     */
    public function __construct(
        private readonly SelectionSourceRegistry $registry
    ) {
    }

    /**
     * @param string $sourceAlias Alias registered in the selection registry.
     * @param string $value The stored filter value.
     * @return string The label, or '' when the value resolves to nothing.
     */
    public function label(string $sourceAlias, string $value): string
    {
        if ($sourceAlias === '' || $value === '' || !$this->registry->has($sourceAlias)) {
            return '';
        }

        try {
            $rows = $this->registry->get($sourceAlias)->resolve([$value]);
        } catch (\Throwable) {
            // A source that cannot resolve costs the filter its label, never
            // the page. The grid behind it is still filtered correctly.
            return '';
        }

        $row = $rows[0] ?? null;
        if (!is_array($row)) {
            return '';
        }

        foreach (self::LABEL_KEYS as $key) {
            if (isset($row[$key]) && is_scalar($row[$key]) && (string) $row[$key] !== '') {
                return (string) $row[$key];
            }
        }

        return '';
    }
}
