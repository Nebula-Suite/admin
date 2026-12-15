<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Model\TwoFactor;

use PHPUnit\Framework\TestCase;
use Nebula\Passkey\Model\TwoFactor\TimeLeftLabel;

class TimeLeftLabelTest extends TestCase
{
    public function testHoursAndMinutesAreRoundedDown(): void
    {
        $label = new TimeLeftLabel();

        $this->assertSame('23 h 41 min', (string) $label->format(23 * 3600 + 41 * 60 + 59));
        $this->assertSame('24 h 0 min', (string) $label->format(24 * 3600));
        $this->assertSame('59 min', (string) $label->format(3599));
        $this->assertSame('1 min', (string) $label->format(60));
        $this->assertSame('less than a minute', (string) $label->format(59));
        $this->assertSame('less than a minute', (string) $label->format(0));
    }
}
