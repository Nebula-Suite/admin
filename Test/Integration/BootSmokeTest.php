<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Test\Integration;

use Magento\Framework\App\ResourceConnection;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Minimal smoke test: proves the Magento integration framework boots in this
 * environment and its ObjectManager resolves a core service. If this passes, the
 * real generator round-trip integration tests can build on it.
 */
class BootSmokeTest extends TestCase
{
    public function testIntegrationFrameworkBootsAndObjectManagerResolvesCore(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        self::assertInstanceOf(
            ResourceConnection::class,
            $objectManager->get(ResourceConnection::class)
        );
    }
}
