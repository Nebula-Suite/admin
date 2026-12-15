<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Enrolment;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * The storefront enrolment settings, read at website scope.
 *
 * Website rather than store view because a customer account belongs to a website: a rule that
 * changed between two store views of one website would let a customer dodge it by switching
 * language.
 */
class EnrolmentConfig
{
    private const XML_ENFORCE = 'nebula_passkey/frontend/enforce_enrolment';
    private const XML_GRACE_DAYS = 'nebula_passkey/frontend/enforce_grace_days';
    private const XML_EXEMPT_GROUPS = 'nebula_passkey/frontend/enforce_exempt_groups';

    /**
     * @param \Magento\Framework\App\Config\ScopeConfigInterface $scopeConfig
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * Whether customers of this website must have a second factor.
     *
     * @param int $websiteId
     * @return bool
     */
    public function isEnforced(int $websiteId): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_ENFORCE, ScopeInterface::SCOPE_WEBSITE, $websiteId);
    }

    /**
     * Days a customer may postpone enrolment, counted from their first visit under enforcement.
     *
     * @param int $websiteId
     * @return int
     */
    public function getGraceDays(int $websiteId): int
    {
        $days = (int) $this->scopeConfig->getValue(self::XML_GRACE_DAYS, ScopeInterface::SCOPE_WEBSITE, $websiteId);

        return max(0, $days);
    }

    /**
     * Customer groups never asked to enrol.
     *
     * @param int $websiteId
     * @return array<int, int>
     */
    public function getExemptGroupIds(int $websiteId): array
    {
        $value = (string) $this->scopeConfig->getValue(
            self::XML_EXEMPT_GROUPS,
            ScopeInterface::SCOPE_WEBSITE,
            $websiteId
        );

        if ($value === '') {
            return [];
        }

        return array_map('intval', explode(',', $value));
    }
}
