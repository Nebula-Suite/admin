<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Product;

use Nebula\Theme\Model\Product\BulkSelectionFingerprint;
use PHPUnit\Framework\TestCase;

final class BulkSelectionFingerprintTest extends TestCase
{
    public function testTheSameSelectionMatchesWhateverItsOrderOrIdType(): void
    {
        $fingerprint = new BulkSelectionFingerprint();

        self::assertTrue($fingerprint->matches([3, 1, 2], $fingerprint->of(['1', '2', '3'])));
    }

    public function testASelectionReplacedInAnotherTabDoesNotMatch(): void
    {
        $fingerprint = new BulkSelectionFingerprint();

        self::assertFalse($fingerprint->matches([1, 2, 2081], $fingerprint->of([1, 2, 3])));
        self::assertFalse($fingerprint->matches([1, 2], $fingerprint->of([1, 2, 3])));
    }

    public function testAMissingFingerprintDoesNotMatch(): void
    {
        $fingerprint = new BulkSelectionFingerprint();

        self::assertFalse($fingerprint->matches([1], null));
        self::assertFalse($fingerprint->matches([1], ['x']));
    }
}
