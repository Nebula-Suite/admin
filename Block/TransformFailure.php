<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Block;

use Magento\Backend\Block\Template;

/**
 * Inline placeholder block scheduled by the bridge when the transform
 * pipeline can't produce a Nebula definition for a uiComponent.
 *
 * Without knockout/requirejs the legacy generator crashes on registry-
 * dependent code paths, so leaving the schedule as <uiComponent> isn't
 * an option. This block renders a small explanatory message in place
 * of the broken UI so the admin page degrades gracefully.
 */
class TransformFailure extends Template
{
    /** @var string */
    protected $_template = 'Nebula_UiBridge::transform-failure.phtml';

    public function getComponentName(): string
    {
        return (string) $this->getData('component_name');
    }

    public function getReason(): string
    {
        return (string) $this->getData('reason');
    }
}
