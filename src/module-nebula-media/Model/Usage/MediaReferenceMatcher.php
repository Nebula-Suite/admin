<?php

declare(strict_types=1);

namespace Nebula\Media\Model\Usage;

use RuntimeException;

/**
 * Whether a stored content value points at a media file, and what to search the database for.
 */
class MediaReferenceMatcher
{
    /**
     * Whether free text references this media-relative path, through a media directive or a media URL.
     */
    public function contains(string $content, string $path): bool
    {
        // `.renditions/` is the resized copy Magento's gallery inserts in place of a large image.
        $pattern = '~(?:/media/+|url\s*=\s*\\\\*["\']?\s*/*)(?:\.renditions/)?' . preg_quote($path, '~')
            . '(?![\p{L}\p{N}_\-\~%]|\.[\p{L}\p{N}])~u';

        foreach ([$content, $this->decode($content)] as $variant) {
            $found = preg_match($pattern, $variant);

            if ($found === false) {
                throw new RuntimeException('Content could not be searched: ' . preg_last_error_msg());
            }

            if ($found === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the whole value is this file, as image fields store it.
     *
     * @param string $value
     * @param string $path media-relative path
     * @param string $baseDirectory where a value without a media prefix is relative to, or ''
     */
    public function isValueOf(string $value, string $path, string $baseDirectory = ''): bool
    {
        $value = ltrim(trim($this->decode($value)), '/');
        $stripped = preg_replace('~^(?:pub/)?media/~', '', $value);

        if ($stripped === $path) {
            return true;
        }

        return $baseDirectory !== '' && $value !== '' && $baseDirectory . '/' . $value === $path;
    }

    /**
     * The spellings under which a path or file name can sit in stored content.
     *
     * @return string[]
     */
    public function spellings(string $needle): array
    {
        $encoded = implode('/', array_map('rawurlencode', explode('/', $needle)));

        // Spellings of a search term, never output.
        // phpcs:disable Magento2.Functions.DiscouragedFunction
        return array_values(array_unique([
            $needle,
            $encoded,
            str_replace(' ', '%20', $needle),
            htmlspecialchars($needle, ENT_QUOTES | ENT_HTML5),
            htmlspecialchars($needle, ENT_QUOTES),
            htmlentities($needle, ENT_COMPAT | ENT_HTML401),
            str_replace('/', '\\/', $needle),
        ]));
        // phpcs:enable
    }

    private function decode(string $content): string
    {
        // Reading stored content back, never output.
        // phpcs:disable Magento2.Functions.DiscouragedFunction
        $content = html_entity_decode($content, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return str_replace('\\/', '/', rawurldecode($content));
        // phpcs:enable
    }
}
