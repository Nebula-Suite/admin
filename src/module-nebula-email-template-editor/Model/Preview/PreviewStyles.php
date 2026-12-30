<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Model\Preview;

/**
 * Builds the `<style>` tags of a rendered email from CSS an admin or theme wrote.
 *
 * Magento's purifier drops `<head>` with every style in it, so these tags are
 * added after purifying. For the preview they have to be safe on their own: the
 * CSS cannot close its tag, load a resource or use a scripting property. A sent
 * mail takes the CSS as it is, which is what a customer receives.
 *
 * The patterns repeat possessively, so a long string or comment cannot run PCRE
 * out of stack and take the whole block with it.
 */
class PreviewStyles
{
    private const STRING = '"(?:[^"\\\\]++|\\\\.)*+"|\'(?:[^\'\\\\]++|\\\\.)*+\'';

    private const BARE_URL = 'url\([^"\')]*+\)';

    private const UNSAFE = '/(?:url|src|image|image-set|expression)\s*\(|@(?:import|font-face|namespace)'
        . '|(?<![\w-])behavior\s*:|-moz-binding/i';

    /**
     * The styles of the document's `<head>` as `<style>` tags, '' when there are none.
     */
    public function fromHead(string $html, bool $sanitize = true): string
    {
        // Comments are matched too, so a style meant for Outlook only stays out.
        $found = preg_match_all(
            '~<!--(?:[^-]++|-(?!->))*+-->'
                . '|<style\b(?<attributes>[^>]*+)>(?<css>(?:[^<]++|<(?!/style\s*+>))*+)</style\s*+>'
                . '|(?<end></head\s*+>)~i',
            $html,
            $matches,
            PREG_SET_ORDER
        );
        if (!$found) {
            return '';
        }

        $tags = '';
        foreach ($matches as $match) {
            if (isset($match['end'])) {
                return $tags;
            }
            if (isset($match['css'])) {
                $tags .= $this->tag($match['css'], $match['attributes'], $sanitize);
            }
        }

        // No closing </head>, so none of the styles are known to be head styles.
        return '';
    }

    /**
     * One `<style>` tag, '' when sanitizing leaves nothing.
     *
     * @param string $attributes Attributes of the original tag; only `media` is kept.
     */
    public function tag(string $css, string $attributes = '', bool $sanitize = true): string
    {
        if ($sanitize) {
            $css = $this->sanitize($css);
            if ($css === '') {
                return '';
            }
        }

        if (preg_match('/\bmedia\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\']+))/i', $attributes, $match) !== 1) {
            return '<style>' . $css . '</style>';
        }

        return '<style media="' . htmlspecialchars(end($match), ENT_QUOTES, 'UTF-8', false) . '">'
            . $css . '</style>';
    }

    /**
     * Drops unsafe declarations one by one. The last check reads the whole result, so CSS
     * that is split differently here than in a browser is dropped entirely.
     */
    private function sanitize(string $css): string
    {
        $css = str_replace("\0", '', $css);
        // A failed pattern gives null, which leaves nothing rather than uncleaned CSS.
        $css = preg_replace(
            [
                '~(' . self::STRING . ')|/\*(?:[^*]++|\*(?!/))*+(?:\*/|$)|<!--|-->~s',
                '/@(?:import|charset|namespace)\b(?:' . self::BARE_URL . '|' . self::STRING
                    . '|[^;{}"\'u]++|u)*+;?/i',
                '/@font-face\s*+\{[^{}]*+\}/i',
            ],
            ['$1', '', ''],
            $css
        ) ?? '';
        $css = preg_replace_callback(
            '/(?:' . self::BARE_URL . '|' . self::STRING . '|\\\\.|[^;{}"\'\\\\u]++|u)++/is',
            fn (array $match): string => $this->isUnsafe($match[0]) ? '' : $match[0],
            $css
        ) ?? '';
        // Only a `<` that starts a tag can end the element, so `<=` stays. This comes last
        // because the removals above can join a `<` to what follows it.
        $css = preg_replace('~<++(?=[a-z/!?])~i', '', $css) ?? '';

        return $this->isUnsafe($css) ? '' : trim($css);
    }

    private function isUnsafe(string $css): bool
    {
        if (preg_match(self::UNSAFE, $css) !== 0) {
            return true;
        }

        // CSS escapes can spell any of the names, `\75 rl(` is `url(`.
        $decoded = preg_replace_callback(
            '/\\\\(?:([0-9a-f]{1,6})(?:\r\n|\s)?|(\r\n|.))/is',
            static function (array $match): string {
                if (isset($match[2])) {
                    return trim($match[2], "\r\n\f");
                }
                $code = (int) hexdec($match[1]);

                return $code > 0 && $code < 128 ? chr($code) : '?';
            },
            $css
        );

        return $decoded === null || preg_match(self::UNSAFE, $decoded) !== 0;
    }
}
