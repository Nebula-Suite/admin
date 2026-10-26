<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\Model\Config\Backend;

use Magento\Framework\App\Config\Value;
use PHPUnit\Framework\TestCase;
use Nebula\Core\Model\Config\Backend\MenuPosition;
use Nebula\Core\Observer\CleanSidebarCacheOnConfigChange;

/**
 * Keeps the `block_html` sweep from coming back, and keeps the thing that replaced it reachable.
 *
 * Cleaning that type empties every block cache entry on the install, for every admin screen and
 * every user, to refresh one sidebar. Putting it back is one line, it looks harmless in a diff, and
 * nothing would report it: the install simply gets slower for everybody after a setting nobody
 * changes twice a year.
 *
 * STRUCTURAL, over the shipped source, for the same reason NebulaRoles' PluginAreaBindingTest is
 * structural over the shipped XML. `MenuPosition` extends `Magento\Framework\App\Config\Value`,
 * whose constructor drags in the model context, the event manager and a resource; building all of
 * that to observe two calls would be a test mostly about mocks. The alternative — copying the body
 * of `afterSave()` into the test and asserting against the copy — is worse than no test, because it
 * passes whatever the real class does.
 */
final class MenuPositionTest extends TestCase
{
    public function testTheBlockCacheTypeIsNeverSwept(): void
    {
        $source = $this->sourceWithoutComments();

        self::assertStringNotContainsString(
            'Cache\Type\Block',
            $source,
            'MenuPosition cleans the block_html cache type again. That empties every block cache '
            . 'entry on the install to refresh one sidebar. Block\Menu already folds menupos: into '
            . 'its cache key, and CleanSidebarCacheOnConfigChange already drops the stale entry on '
            . 'this very save.'
        );
        self::assertStringNotContainsString('block_html', $source);
    }

    /**
     * The link the removal rests on, and the one nothing else asserts.
     *
     * `CleanSidebarCacheOnConfigChange` only acts when the saved object `instanceof Value`. If
     * `MenuPosition` ever stopped extending it, the observer would silently stop firing for this
     * setting and the sidebar would go stale with no error anywhere — the same class of failure the
     * block sweep was papering over.
     */
    public function testTheSidebarObserverStillMatchesThisBackendModel(): void
    {
        self::assertTrue(
            is_subclass_of(MenuPosition::class, Value::class),
            'MenuPosition no longer extends Value, so CleanSidebarCacheOnConfigChange will not '
            . 'recognise this save and nothing drops the rendered sidebar.'
        );

        $observed = (new \ReflectionMethod(CleanSidebarCacheOnConfigChange::class, 'execute'))
            ->getDeclaringClass()
            ->getFileName();
        self::assertIsString($observed);
        self::assertStringContainsString(
            'instanceof Value',
            (string) file_get_contents($observed),
            'The observer no longer gates on Value, so this test is asserting the wrong link.'
        );
    }

    private function sourceWithoutComments(): string
    {
        $file = (new \ReflectionClass(MenuPosition::class))->getFileName();
        self::assertIsString($file);

        $source = file_get_contents($file);
        self::assertIsString($source);

        // The docblock explains at length why the sweep is gone, and naming it there is the point.
        return (string) preg_replace('~/\*\*.*?\*/~s', '', $source);
    }
}
