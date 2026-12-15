<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Plugin\Bundle;

use Magento\Catalog\Api\Data\ProductExtensionInterface;

/**
 * The product extension shape the bundle helper needs, owned by the test. The generated
 * `ProductExtension` only has the bundle accessors on installs whose generation included
 * Magento_Bundle's extension attributes, so the test cannot rely on it. A mock of this abstract
 * class supplies every other method the local interface happens to declare.
 */
abstract class BundleProductExtension implements ProductExtensionInterface
{
    /**
     * @return mixed
     */
    abstract public function getBundleProductOptions();

    /**
     * @param mixed $bundleProductOptions
     * @return $this
     */
    abstract public function setBundleProductOptions($bundleProductOptions);
}
