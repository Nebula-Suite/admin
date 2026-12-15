<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Model;

/**
 * The one shape a label colour may take: `#rrggbb`, lower case.
 *
 * Labels now store a Tone; this only reads the hex colours saved before the palette, for
 * Tone::nearest().
 */
class Colour
{
    /**
     * The colour in `#rrggbb` form, or null when the value is not a hex colour. `#rgb` is expanded.
     *
     * @param string $value
     * @return string|null
     */
    public static function normalise(string $value): ?string
    {
        $value = strtolower(trim($value));
        if (preg_match('/^#[0-9a-f]{6}$/', $value) === 1) {
            return $value;
        }
        if (preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $value, $match) === 1) {
            return '#' . $match[1] . $match[1] . $match[2] . $match[2] . $match[3] . $match[3];
        }

        return null;
    }
}
