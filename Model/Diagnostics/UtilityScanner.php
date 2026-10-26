<?php

declare(strict_types=1);

namespace Nebula\Component\Model\Diagnostics;

/**
 * The text half of the utility-coverage check: which raw Tailwind utilities a
 * piece of admin markup uses, and which class selectors a stylesheet defines.
 *
 * Pure string functions, kept apart from the filesystem walk so the tokenizer
 * can be tested against literal markup. Ported from the repository's
 * check_pro_utilities.py, whose lessons are encoded below: whole tokens only
 * (a prefix match once reported a negative fractional inset as a missing
 * integer one), raw
 * utilities only (a module's own `.acme-thing__part` is styled by the module's
 * own stylesheet and is not what this check is about), and nothing decided at
 * runtime (a class list built around a placeholder cannot be read statically).
 */
class UtilityScanner
{
    /**
     * A raw Tailwind utility, optionally behind variants (`hover:`, `md:`, `dark:`…).
     *
     * A permissive family list rather than a full grammar: the cost of a family
     * missing here is a class the check does not look at, never a false report.
     */
    private const UTILITY = '/^-?(?:(?:sm|md|lg|xl|2xl|hover|focus|focus-within|focus-visible|active|disabled|'
        . 'group-hover|group-open|peer-focus|dark|first|last|odd|even|open|print):)*'
        . '(?:'
        . '[pm][xytrbl]?-|gap(?:-[xy])?-|space-[xy]-|w-|h-|size-|min-[wh]-|max-[wh]-|'
        . 'text-|bg-|border(?:-[trblxy])?(?:-|$)|rounded(?:-[a-z]+)?(?:-|$)|shadow(?:-|$)|'
        . 'ring(?:-|$)|outline(?:-|$)|divide-[xy](?:-|$)|opacity-|z-|inset-|top-|right-|bottom-|left-|'
        . 'grid-cols-|col-span-|row-span-|flex-|items-|justify-|self-|place-|order-(?:\d+|first|last|none)$|'
        . 'font-|leading-|tracking-|line-clamp-|whitespace-|break-|truncate$|'
        . 'cursor-|select-|pointer-events-|overflow-|object-|aspect-|'
        . 'transition(?:-|$)|duration-|delay-|ease-|animate-|scale-|rotate-|translate-[xy]-|'
        . 'flex$|grid$|block$|inline$|inline-block$|inline-flex$|hidden$|table$|table-cell$|contents$|'
        . 'absolute$|relative$|fixed$|sticky$|static$|'
        . 'uppercase$|lowercase$|capitalize$|italic$|underline$|antialiased$|sr-only$|'
        . 'container$|mx-auto$|backdrop-blur(?:-|$)|blur(?:-|$)|filter$|isolate$'
        . ')/';

    /**
     * Matches `class="..."` and, because the substring is the same, the inside
     * of Alpine's `:class="..."` bindings. Those hold an EXPRESSION rather than
     * a class list, so tokens arrive wrapped in the expression's own quotes and
     * punctuation and are trimmed in {@see utilitiesUsedIn()}.
     */
    private const CLASS_ATTRIBUTE = '/class="([^"]*)"|class=\'([^\']*)\'/';

    public function isUtility(string $token): bool
    {
        return preg_match(self::UTILITY, $token) === 1;
    }

    /**
     * Every raw utility inside a class attribute of $markup, deduplicated, in
     * order of first appearance.
     *
     * @return list<string>
     */
    public function utilitiesUsedIn(string $markup): array
    {
        $used = [];
        preg_match_all(self::CLASS_ATTRIBUTE, $markup, $matches, PREG_SET_ORDER);

        foreach ($matches as $match) {
            $blob = $match[1] !== '' ? $match[1] : ($match[2] ?? '');

            // A class list built around a template placeholder is decided at runtime.
            if (str_contains($blob, '<?') || str_contains($blob, '${') || str_contains($blob, '{{')) {
                continue;
            }

            foreach (preg_split('/\s+/', $blob, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $token) {
                // Strip the surrounding syntax of an Alpine expression: quotes, and the
                // punctuation of a ternary. A variant colon is internal, never trailing, so
                // trimming only the ENDS cannot damage `hover:bg-gray-200`.
                $token = trim($token, '\'"(),:;?');

                if ($token === '' || str_starts_with($token, '$') || !$this->isUtility($token)) {
                    continue;
                }

                $used[$token] = true;
            }
        }

        return array_keys($used);
    }

    /**
     * Every class selector $css defines, unescaped back to markup spelling
     * (the escaped variant colon of a responsive selector is a plain colon in
     * a class attribute).
     *
     * @return array<string, true>
     */
    public function classesDefinedIn(string $css): array
    {
        $defined = [];
        // A class name cannot start with an unescaped digit and a selector's dot is never
        // preceded by one, which is what keeps `1.5rem` and `-.375rem` out of the answer.
        preg_match_all('/(?<!\d)\.(?![0-9])((?:[\w-]|\\\\.)+)/', $css, $matches);

        foreach ($matches[1] as $raw) {
            $defined[(string) preg_replace('/\\\\(.)/', '$1', $raw)] = true;
        }

        return $defined;
    }
}
