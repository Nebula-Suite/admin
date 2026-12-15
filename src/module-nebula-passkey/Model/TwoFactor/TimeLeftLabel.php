<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\TwoFactor;

use Magento\Framework\Phrase;

/**
 * "23 h 41 min", for the time left in the setup grace period.
 *
 * Rounded down to the minute, so the label never promises time that is not there.
 */
class TimeLeftLabel
{
    /**
     * @param int $seconds
     * @return \Magento\Framework\Phrase
     */
    public function format(int $seconds): Phrase
    {
        $minutes = intdiv(max(0, $seconds), 60);

        if ($minutes < 1) {
            return __('less than a minute');
        }

        $hours = intdiv($minutes, 60);
        $minutes %= 60;

        if ($hours === 0) {
            return __('%1 min', $minutes);
        }

        return __('%1 h %2 min', $hours, $minutes);
    }
}
