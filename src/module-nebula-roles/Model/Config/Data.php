<?php

declare(strict_types=1);

namespace Nebula\Roles\Model\Config;

use Magento\Framework\Config\Data as ConfigData;
use Magento\Framework\Config\CacheInterface;
use Magento\Framework\Serialize\SerializerInterface;

/**
 * Cached, merged roles.xml.
 *
 * Cached under the config cache like every other XML config, so a template
 * change needs `cache:clean config` in developer mode — same contract as adding
 * a system.xml field.
 */
class Data extends ConfigData
{
    public function __construct(
        Reader $reader,
        CacheInterface $cache,
        string $cacheId = 'nebula_roles',
        ?SerializerInterface $serializer = null
    ) {
        parent::__construct($reader, $cache, $cacheId, $serializer);
    }
}
