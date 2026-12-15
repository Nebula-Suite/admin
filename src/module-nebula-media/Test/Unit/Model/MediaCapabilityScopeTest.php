<?php

declare(strict_types=1);

namespace Nebula\Media\Test\Unit\Model;

use PHPUnit\Framework\TestCase;

/**
 * The capability pool must be filled from `etc/adminhtml/di.xml`, and from nowhere else.
 *
 * This is not a style preference. Magento merges di.xml files WITHIN a scope and then lets the
 * area scope OVERRIDE the global one argument by argument; it does not merge an array argument
 * ACROSS scopes. Free declared `capabilities` globally and Nebula Image declares the same argument
 * in its `etc/adminhtml/di.xml`, so the two did not add up to four capabilities. Pro's three won
 * and free's own `insert` was deleted.
 *
 * Measured 2026-08-21 on a Pro install: the media page's `x-data` carried `focal`, `editor` and
 * `history` and no `insert`. `Browser::getUploadAccept()` read null, fell back to
 * `image/jpeg,image/png,image/gif`, and the file dialog greyed out WebP and AVIF — the two formats
 * Pro had just widened `Storage` to accept. The picker's alignment list went with it.
 *
 * Every property that makes this hard to catch is worth naming, because they all recur:
 *
 *   - It is invisible on Free. Nothing else registers there, so the global declaration survives
 *     and the page is correct. The defect appears only when Pro is installed.
 *   - It is not an error. A capability that is absent renders as a missing feature, never as an
 *     exception, and `getUploadAccept()` has a deliberate fallback that made the wrong answer
 *     look like a considered one.
 *   - It is not visible in either file. Both declarations are individually correct. Only the pair
 *     is wrong, and no tool reads both.
 *
 * So this reads the SHIPPED xml, on the {@see \Nebula\Image\Test\Unit\MediaPoolRegistrationTest}
 * pattern: no bootstrap, no object manager, because the question is about the files.
 */
final class MediaCapabilityScopeTest extends TestCase
{
    private const POOL = 'Nebula\Media\Model\MediaCapabilityPool';
    private const ARGUMENT = 'capabilities';

    private function etc(string $file): string
    {
        return dirname(__DIR__, 3) . '/etc/' . $file;
    }

    private function poolArgument(string $file): ?\SimpleXMLElement
    {
        $path = $this->etc($file);
        if (!is_file($path)) {
            return null;
        }

        $xml = simplexml_load_file($path);
        self::assertNotFalse($xml, $file . ' is not parseable XML.');

        $found = $xml->xpath(
            sprintf('//type[@name="%s"]/arguments/argument[@name="%s"]', self::POOL, self::ARGUMENT)
        );

        return $found ? $found[0] : null;
    }

    public function testAdminhtmlScopeRegistersTheInsertCapability(): void
    {
        $argument = $this->poolArgument('adminhtml/di.xml');

        self::assertNotNull(
            $argument,
            'etc/adminhtml/di.xml must fill MediaCapabilityPool. Without it the pool is empty on a '
            . 'Free install and the media page loses its own insert capability.'
        );

        $names = [];
        foreach ($argument->item as $item) {
            $names[] = (string) $item['name'];
        }

        self::assertContains(
            'insert',
            $names,
            'The free package must register its own `insert` capability, so the seam has a consumer '
            . 'proving it works.'
        );
    }

    /**
     * The actual regression guard. A future edit that "tidies" this back into the global file
     * restores the bug exactly, and restores it silently.
     */
    public function testGlobalScopeDoesNotFillThePool(): void
    {
        self::assertNull(
            $this->poolArgument('di.xml'),
            'etc/di.xml must NOT declare MediaCapabilityPool::$capabilities. An area-scope '
            . 'declaration overrides a global one rather than merging with it, so a global entry '
            . 'here is deleted the moment any module registers a capability in etc/adminhtml/di.xml '
            . '— which Nebula Image does. Register in etc/adminhtml/di.xml instead.'
        );
    }
}
