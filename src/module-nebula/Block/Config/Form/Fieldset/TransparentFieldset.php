<?php

declare(strict_types=1);

namespace Nebula\Core\Block\Config\Form\Fieldset;

use Magento\Framework\Data\Form\Element\AbstractElement;
use Nebula\Core\Block\Config\Form\Fieldset;

/**
 * Pass-through fieldset renderer: emits the child groups (through Nebula's child
 * rendering, so they become Nebula sub-panels) and drops this group's own
 * chrome.
 *
 * Used for Adobe's "Payment Services" container
 * (magento_payments_legacy, frontend_model Fieldset\Payment). That vendor block
 * renders a marketing banner (card logos + "Accept debit/credit cards…") around
 * the real config. Routing it here bypasses the banner entirely and lets the
 * config sub-groups (General Configuration, Credit Card Fields, Apple Pay, …)
 * surface as direct sub-panels of the Recommended Solutions panel.
 */
class TransparentFieldset extends Fieldset
{
    public function render(AbstractElement $element)
    {
        // Dropping a vendor group's chrome is a Nebula editorial decision about the Nebula
        // config screen. On Magento's own screen the banner is part of what that theme renders.
        if (!$this->isNebulaRendering()) {
            return parent::render($element);
        }

        return $this->_getChildrenElementsHtml($element);
    }
}
