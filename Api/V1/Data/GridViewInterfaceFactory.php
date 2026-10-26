<?php

declare(strict_types=1);

namespace Nebula\Grid\Api\V1\Data;

use Magento\Framework\ObjectManagerInterface;

/**
 * Factory for {@see GridViewInterface}.
 *
 * Magento normally code-generates `{Interface}Factory` classes on demand (via
 * \Magento\Framework\Code\Generator\Autoloader), which only fires under a full app
 * bootstrap. This module's unit-test suite boots plain Composer autoloading only (see
 * phpunit.xml.dist), so an ungenerated factory is not loadable there. Hand-authoring it
 * here — in the exact shape the generator would produce (@see
 * \Magento\Customer\Model\GroupFactory for reference) — keeps GridViewManager
 * unit-testable without an integration bootstrap while remaining 100% interchangeable
 * with a generated factory in production; Magento's generator is only ever consulted as
 * a fallback when normal autoloading fails, so it will never touch this class.
 */
class GridViewInterfaceFactory
{
    public function __construct(
        private readonly ObjectManagerInterface $objectManager,
        private readonly string $instanceName = GridViewInterface::class,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(array $data = []): GridViewInterface
    {
        return $this->objectManager->create($this->instanceName, $data);
    }
}
