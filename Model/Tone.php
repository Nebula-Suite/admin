<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Model;

/**
 * The fixed set of label colours. A label stores a tone name and the storefront prints it as the
 * class nebula-product-label--tone-<name>, which module.css paints from the theme's colour tokens.
 * Nothing per label reaches a stylesheet or a style attribute, so the CSP needs no hash for it.
 */
class Tone
{
    public const DARK = 'dark';
    public const LIGHT = 'light';
    public const PRIMARY = 'primary';
    public const SECONDARY = 'secondary';
    public const SUCCESS = 'success';
    public const WARNING = 'warning';
    public const ERROR = 'error';
    public const INFO = 'info';

    public const DEFAULT = self::DARK;

    /** Lab chroma under which a colour reads as grey rather than as a hue. */
    private const NEUTRAL_CHROMA = 15.0;

    /**
     * Each tone with its admin name and the fill it shows on the default NFT theme, which is also
     * module.css's literal fallback. Primary is left out of nearest(): its fill is the brand colour,
     * which a stored hex cannot be matched to.
     */
    public const TONES = [
        self::DARK => ['label' => 'Dark', 'fill' => '#111827'],
        self::LIGHT => ['label' => 'Light', 'fill' => '#ffffff'],
        self::PRIMARY => ['label' => 'Brand colour', 'fill' => null],
        self::SECONDARY => ['label' => 'Grey', 'fill' => '#4b5563'],
        self::SUCCESS => ['label' => 'Green', 'fill' => '#15803d'],
        self::WARNING => ['label' => 'Amber', 'fill' => '#f09e2e'],
        self::ERROR => ['label' => 'Red', 'fill' => '#d40000'],
        self::INFO => ['label' => 'Blue', 'fill' => '#2563eb'],
    ];

    /**
     * The tone names, in admin order.
     *
     * @return string[]
     */
    public static function names(): array
    {
        return array_keys(self::TONES);
    }

    /**
     * The tone when the value is one, the default otherwise.
     *
     * @param string $value
     * @return string
     */
    public static function resolve(string $value): string
    {
        return isset(self::TONES[$value]) ? $value : self::DEFAULT;
    }

    /**
     * The tone whose fill looks closest to a hex colour, by CIE76 distance in Lab, or the default
     * when the value is not a hex colour. A coloured value only matches a coloured tone and a grey
     * one only a grey tone, since plain Lab distance would turn a dark teal into grey.
     *
     * @param string $hex
     * @return string
     */
    public static function nearest(string $hex): string
    {
        $colour = Colour::normalise($hex);
        if ($colour === null) {
            return self::DEFAULT;
        }

        $lab = self::lab($colour);
        $neutral = self::isNeutral($lab);
        $best = self::DEFAULT;
        $bestDistance = INF;
        foreach (self::TONES as $tone => $definition) {
            if ($definition['fill'] === null) {
                continue;
            }
            $fill = self::lab($definition['fill']);
            if (self::isNeutral($fill) !== $neutral) {
                continue;
            }
            $distance = ($lab[0] - $fill[0]) ** 2 + ($lab[1] - $fill[1]) ** 2 + ($lab[2] - $fill[2]) ** 2;
            if ($distance < $bestDistance) {
                $best = $tone;
                $bestDistance = $distance;
            }
        }

        return $best;
    }

    /**
     * @param array{float, float, float} $lab
     * @return bool
     */
    private static function isNeutral(array $lab): bool
    {
        return hypot($lab[1], $lab[2]) < self::NEUTRAL_CHROMA;
    }

    /**
     * A `#rrggbb` colour in CIE Lab under D65.
     *
     * @param string $hex
     * @return array{float, float, float}
     */
    private static function lab(string $hex): array
    {
        $linear = array_map(
            static function (string $pair): float {
                $channel = hexdec($pair) / 255;
                return $channel <= 0.04045 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
            },
            str_split(substr($hex, 1), 2)
        );
        [$r, $g, $b] = $linear;
        $xyz = [
            (0.4124 * $r + 0.3576 * $g + 0.1805 * $b) / 0.95047,
            0.2126 * $r + 0.7152 * $g + 0.0722 * $b,
            (0.0193 * $r + 0.1192 * $g + 0.9505 * $b) / 1.08883,
        ];
        [$x, $y, $z] = array_map(
            static fn (float $t): float => $t > 216 / 24389 ? $t ** (1 / 3) : (24389 / 27 * $t + 16) / 116,
            $xyz
        );

        return [116 * $y - 16, 500 * ($x - $y), 200 * ($y - $z)];
    }
}
