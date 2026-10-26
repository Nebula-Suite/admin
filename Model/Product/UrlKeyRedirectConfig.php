<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Product;

use Magento\Framework\App\Config\ScopeConfigInterface;

/**
 * The store configuration as core's product rewrite regenerator reads it, with the admin's redirect choice.
 *
 * Core's CurrentUrlRewritesRegenerator::generate() (2.4.9, lines 136-142) overwrites a product's
 * `save_rewrites_history` with `catalog/seo/save_rewrites_history`, so the product form's "Create Permanent
 * Redirect for old URL" box decides nothing in core. Injected into that regenerator only, this answers the
 * setting with the posted choice while one is held, and with the store configuration otherwise.
 */
class UrlKeyRedirectConfig implements ScopeConfigInterface
{
    private const SAVE_REWRITES_HISTORY = 'catalog/seo/save_rewrites_history';

    private ?bool $choice = null;

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * Runs a generation with the admin's choice standing in for the store setting.
     *
     * @template T
     * @param bool $keepHistory
     * @param callable(): T $generate
     * @return T
     */
    public function withChoice(bool $keepHistory, callable $generate): mixed
    {
        $previous = $this->choice;
        $this->choice = $keepHistory;
        try {
            return $generate();
        } finally {
            $this->choice = $previous;
        }
    }

    /**
     * @param string $path
     * @param string $scopeType
     * @param null|int|string $scopeCode
     * @return mixed
     */
    public function getValue($path, $scopeType = ScopeConfigInterface::SCOPE_TYPE_DEFAULT, $scopeCode = null)
    {
        return $this->scopeConfig->getValue($path, $scopeType, $scopeCode);
    }

    /**
     * @param string $path
     * @param string $scopeType
     * @param null|int|string $scopeCode
     * @return bool
     */
    public function isSetFlag($path, $scopeType = ScopeConfigInterface::SCOPE_TYPE_DEFAULT, $scopeCode = null)
    {
        if ($path === self::SAVE_REWRITES_HISTORY && $this->choice !== null) {
            return $this->choice;
        }

        return $this->scopeConfig->isSetFlag($path, $scopeType, $scopeCode);
    }
}
