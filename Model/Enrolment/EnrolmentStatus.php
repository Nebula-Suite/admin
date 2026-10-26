<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Enrolment;

/**
 * Where one customer stands against the enrolment rule.
 */
final class EnrolmentStatus
{
    private const DAY = 86400;

    /**
     * @param bool $required Whether the customer still has to enrol
     * @param int $graceEndsAt Unix timestamp the grace period ends at; 0 when there is none left
     */
    public function __construct(
        private readonly bool $required,
        private readonly int $graceEndsAt = 0
    ) {
    }

    /**
     * @return bool
     */
    public function isRequired(): bool
    {
        return $this->required;
    }

    /**
     * Whether the customer may still postpone enrolment.
     *
     * @return bool
     */
    public function isInGrace(): bool
    {
        return $this->required && $this->graceEndsAt > 0;
    }

    /**
     * Whole days left to postpone, rounding a partial day up so the last day reads as 1, not 0.
     *
     * @param int $now Unix timestamp
     * @return int
     */
    public function daysLeft(int $now): int
    {
        return $this->isInGrace() ? max(0, (int) ceil(($this->graceEndsAt - $now) / self::DAY)) : 0;
    }
}
