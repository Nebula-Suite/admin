<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\ScopeHint;

/**
 * One scope below the current one whose own saved value differs from its parent's.
 */
class ScopeOverride
{
    /**
     * @param string $scopeType `websites` or `stores`
     * @param mixed $rawValue The value as stored in core_config_data
     * @param string $displayValue Plain text, not escaped
     */
    public function __construct(
        private readonly string $scopeType,
        private readonly string $scopeCode,
        private readonly string $scopeName,
        private readonly int $scopeId,
        private readonly string $websiteCode,
        private readonly mixed $rawValue,
        private readonly string $displayValue
    ) {
    }

    public function getScopeType(): string
    {
        return $this->scopeType;
    }

    public function getScopeCode(): string
    {
        return $this->scopeCode;
    }

    public function getScopeName(): string
    {
        return $this->scopeName;
    }

    public function getScopeId(): int
    {
        return $this->scopeId;
    }

    public function getWebsiteCode(): string
    {
        return $this->websiteCode;
    }

    public function getRawValue(): mixed
    {
        return $this->rawValue;
    }

    public function getDisplayValue(): string
    {
        return $this->displayValue;
    }
}
