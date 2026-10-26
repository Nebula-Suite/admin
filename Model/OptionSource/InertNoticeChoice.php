<?php

declare(strict_types=1);

namespace Nebula\User\Model\OptionSource;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * The three answers to "show the swallowed-legacy-call pill?" (#325).
 *
 * Three and not two because "never answered" is a real state and has to stay
 * reachable: it follows developer mode, which is what the pill did before the
 * option existed. A yes/no control would force every administrator who opens
 * this screen into a permanent answer just by saving it.
 *
 * The empty value is the inherit case, matching how Magento's own
 * "Use system value" reads.
 */
class InertNoticeChoice implements OptionSourceInterface
{
    public const INHERIT = '';
    public const SHOW = '1';
    public const HIDE = '0';

    /**
     * @return array<int, array{value: string, label: \Magento\Framework\Phrase}>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => self::INHERIT, 'label' => __('Follow developer mode (default)')],
            ['value' => self::SHOW, 'label' => __('Always show')],
            ['value' => self::HIDE, 'label' => __('Never show')],
        ];
    }
}
