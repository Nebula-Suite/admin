<?php

declare(strict_types=1);

namespace Nebula\Core\Plugin\Config;

use Magento\Config\Block\System\Config\Form\Fieldset;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Nebula\Core\Api\V1\AdminThemeStateInterface;
use Nebula\Core\Model\Config\Theme;

/**
 * Hides the pure-marketing sub-blocks on the Payment Methods config page unless
 * the Nebula theme setting nebula/theme/show_payment_recommendations is on:
 *  - "mollie_payments"  → Mollie "Hyvä's Top Pick" banner
 *  - "magento_payments" → the "Go to Payment Services" dashboard link
 *
 * Matching is by the element's own group id, so it only ever affects those two
 * marketing groups. The sibling "magento_payments_legacy" group, which carries
 * the actual Adobe/PayPal payment configuration, is never matched and never
 * touched.
 */
class HidePaymentMarketing
{
    private const MARKETING_GROUPS = ['mollie_payments', 'magento_payments'];

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly AdminThemeStateInterface $themeState,
    ) {
    }

    /**
     * @param Fieldset $subject
     * @param callable $proceed
     * @param AbstractElement $element
     * @return string
     */
    public function aroundRender(Fieldset $subject, callable $proceed, AbstractElement $element)
    {
        // A Nebula opinion about what belongs on the Payment Methods screen. Under a legacy
        // admin theme the screen is Magento's, and so is the decision.
        if (!$this->themeState->isNebulaRendering()) {
            return $proceed($element);
        }

        $group = $element->getGroup();
        $groupId = is_array($group) ? (string) ($group['id'] ?? '') : '';

        if (
            in_array($groupId, self::MARKETING_GROUPS, true)
            && !$this->scopeConfig->isSetFlag(Theme::XML_PATH_SHOW_PAYMENT_RECOMMENDATIONS)
        ) {
            return '';
        }

        return $proceed($element);
    }
}
