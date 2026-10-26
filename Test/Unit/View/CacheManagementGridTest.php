<?php

declare(strict_types=1);

namespace Nebula\System\Test\Unit\View;

use PHPUnit\Framework\TestCase;

/**
 * Cache management grid definition.
 *
 * Core shows each flush button only to a role holding its own resource, so the
 * definition must carry the same resource the matching controller enforces.
 */
class CacheManagementGridTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function buttonAcls(): array
    {
        return [
            'flush magento cache' => ['adminhtml/cache/flushSystem', 'Magento_Backend::flush_magento_cache'],
            'flush cache storage' => ['adminhtml/cache/flushAll', 'Magento_Backend::flush_cache_storage'],
        ];
    }

    /**
     * @param string $url
     * @param string $acl
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('buttonAcls')]
    public function testFlushButtonCarriesCoreResource(string $url, string $acl): void
    {
        $definition = json_decode(
            (string) file_get_contents(dirname(__DIR__, 3) . '/view/adminhtml/grid/cache_management.json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $matches = array_values(array_filter(
            $definition['settings']['buttons'],
            static fn (array $button): bool => $button['url'] === $url
        ));

        $this->assertCount(1, $matches);
        $this->assertSame($acl, $matches[0]['acl']);
    }
}
