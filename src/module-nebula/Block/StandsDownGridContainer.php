<?php

declare(strict_types=1);

namespace Nebula\Core\Block;

use Magento\Backend\Block\Widget\Context;
use Nebula\Core\Api\V1\AdminThemeStateInterface;

/**
 * The wiring a `Widget\Grid\Container` replacement needs to ask whether Nebula is rendering.
 *
 * Thirteen blocks in this estate replace a stock grid container by DI preference and override
 * `_toHtml()` to emit a Nebula grid instead. Every one of them extends a different Magento class,
 * so there is no base class to put this in, and every one of those Magento classes inherits the
 * same `Widget\Grid\Container` constructor, so there is no reason for thirteen copies of it either.
 *
 * A trait constructor is still a real constructor: reflection reports it on the using class and
 * `ConstructorIntegrityTest` checks the forwarded arguments here once instead of thirteen times.
 *
 * Using it is two steps, and the second is the one that matters:
 *
 *     use StandsDownGridContainer;
 *
 *     protected function _toHtml(): string
 *     {
 *         if (!$this->isNebulaRendering()) {
 *             return parent::_toHtml();
 *         }
 *         ...
 */
trait StandsDownGridContainer
{
    private AdminThemeStateInterface $themeState;

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        Context $context,
        AdminThemeStateInterface $themeState,
        array $data = []
    ) {
        $this->themeState = $themeState;
        parent::__construct($context, $data);
    }

    protected function isNebulaRendering(): bool
    {
        return $this->themeState->isNebulaRendering();
    }
}
