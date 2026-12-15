<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Filter\TranslitUrl;

/**
 * Formats a landing page URL key by the rules a product URL key follows.
 *
 * TranslitUrl is the filter Product\Url::formatUrlKey() reaches through the filter manager, so
 * "Café Crème" becomes "cafe-creme" here exactly as it would for a product, including any
 * conversions the store configured under url/convert. A merchant typing the same words into both
 * forms gets the same slug.
 *
 * One difference: a typed key may be a path. Each segment is formatted on its own and the slashes
 * kept, because existing pages already live at nested URLs and a resave must not move them.
 */
class UrlKey
{
    private readonly TranslitUrl $translitUrl;

    /**
     * The argument is optional because Pro and older callers build this with `new UrlKey()`.
     * Without it the built-in transliteration table applies, minus any url/convert store config.
     *
     * @param TranslitUrl|null $translitUrl
     */
    public function __construct(?TranslitUrl $translitUrl = null)
    {
        $this->translitUrl = $translitUrl ?? new TranslitUrl(self::emptyConfig());
    }

    /**
     * A key the merchant typed, which may hold slashes.
     */
    public function normalise(string $value): string
    {
        $segments = array_map(
            fn (string $segment): string => $this->fromText($segment),
            explode('/', $value)
        );

        return implode('/', array_filter($segments, static fn (string $segment): bool => $segment !== ''));
    }

    /**
     * A key generated from a heading or title, where a slash is punctuation and not a path.
     */
    public function fromText(string $value): string
    {
        return (string) $this->translitUrl->filter($value);
    }

    /**
     * A config with no url/convert entries, so TranslitUrl keeps only its built-in table.
     *
     * @return ScopeConfigInterface
     */
    private static function emptyConfig(): ScopeConfigInterface
    {
        return new class implements ScopeConfigInterface {
            /**
             * @param string $path
             * @param string $scopeType
             * @param null|int|string $scopeCode
             * @return mixed
             */
            public function getValue($path, $scopeType = ScopeConfigInterface::SCOPE_TYPE_DEFAULT, $scopeCode = null)
            {
                return null;
            }

            /**
             * @param string $path
             * @param string $scopeType
             * @param null|int|string $scopeCode
             * @return bool
             */
            public function isSetFlag($path, $scopeType = ScopeConfigInterface::SCOPE_TYPE_DEFAULT, $scopeCode = null)
            {
                return false;
            }
        };
    }
}
