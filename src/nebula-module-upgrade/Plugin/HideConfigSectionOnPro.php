<?php

declare(strict_types=1);

namespace Nebula\Upgrade\Plugin;

use Magento\Config\Model\Config\Structure\Element\Section;
use Nebula\Core\Model\Edition;

/**
 * Drops the "Nebula Pro / Pro Upsell" configuration section on a Pro install, from the
 * navigation and from a direct URL.
 */
class HideConfigSectionOnPro
{
    private const SECTION_ID = 'nebula_upgrade';

    public function __construct(private readonly Edition $edition)
    {
    }

    /**
     * @param Section $subject
     * @param bool $result
     * @return bool
     */
    public function afterIsVisible(Section $subject, bool $result): bool
    {
        return $result && !$this->hides($subject);
    }

    /**
     * @param Section $subject
     * @param bool $result
     * @return bool
     */
    public function afterIsAllowed(Section $subject, bool $result): bool
    {
        return $result && !$this->hides($subject);
    }

    private function hides(Section $section): bool
    {
        return $section->getId() === self::SECTION_ID && $this->edition->isPro();
    }
}
