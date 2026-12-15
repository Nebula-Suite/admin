<?php

declare(strict_types=1);

namespace Nebula\Core\Block\Config\Form\Fieldset;

use Magento\Backend\Block\Context;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\View\Helper\Js;
use Magento\Framework\View\Helper\SecureHtmlRenderer;
use Magento\Paypal\Block\Adminhtml\System\Config\Fieldset\Expanded;
use Nebula\Core\Api\V1\AdminThemeStateInterface;
use Nebula\Core\Block\Config\Form\Fieldset as NebulaFieldset;

/**
 * Renderer for PayPal's "Expanded" fieldset groups on the Payment Methods page.
 *
 * "Merchant Location" (account) and "Recommended Solutions"
 * (recommended_solutions) are re-rendered with Nebula chrome so they become
 * proper collapsible panels (and the vendor double header goes away).
 *
 * recommended_solutions is now safe to Nebula-chrome because its config child
 * (magento_payments_legacy) is routed through TransparentFieldset and its
 * config groups through the Nebula fieldset — so the whole subtree renders via
 * Nebula's "instanceof self" path instead of the value-cell extraction that
 * previously collapsed it. The remaining Expanded groups (the bulky PayPal
 * method containers) are still rendered verbatim by the vendor.
 */
class PaymentGroup extends Expanded
{
    private const NEBULA_CHROME_GROUPS = ['account', 'recommended_solutions'];

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        Context $context,
        Session $authSession,
        Js $jsHelper,
        private readonly AdminThemeStateInterface $themeState,
        array $data = [],
        ?SecureHtmlRenderer $secureRenderer = null
    ) {
        parent::__construct($context, $authSession, $jsHelper, $data, $secureRenderer);
    }

    public function render(AbstractElement $element)
    {
        // Re-chroming PayPal's fieldset is for Nebula's config screen. On Magento's own screen
        // PayPal's rendering is the one that belongs, and the Nebula fieldset this would borrow
        // stands down anyway, so the detour would buy a slower route to the same markup.
        if (!$this->themeState->isNebulaRendering()) {
            return parent::render($element);
        }

        if (in_array($this->groupId($element), self::NEBULA_CHROME_GROUPS, true)) {
            /** @var NebulaFieldset $nebula */
            $nebula = $this->getLayout()->createBlock(NebulaFieldset::class);
            $nebula->setForm($this->getForm());
            $nebula->setConfigData($this->getConfigData());

            return $nebula->render($element);
        }

        return parent::render($element);
    }

    /**
     * Bare group id from the system.xml structure, attached to the fieldset
     * element via 'group' => $group->getData() in
     * Magento\Config\Block\System\Config\Form::_initGroup().
     */
    private function groupId(AbstractElement $element): string
    {
        $group = $element->getGroup();

        return is_array($group) ? (string) ($group['id'] ?? '') : '';
    }
}
