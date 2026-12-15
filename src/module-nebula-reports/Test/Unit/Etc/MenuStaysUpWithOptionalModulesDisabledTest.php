<?php

declare(strict_types=1);

namespace Nebula\Reports\Test\Unit\Etc;

use PHPUnit\Framework\TestCase;

/**
 * The whole admin once fatalled on every request when PayPal was disabled, and the cause was
 * this file: an <update> on an id another module owns. Core's menu builder creates an item for
 * every command id; when the owner is disabled, the <update> is the only command left, the
 * item has no title or resource, and Menu\Item's validator throws from Menu\Config::getMenu().
 *
 * Two invariants keep that from coming back, checked against the XML rather than a booted
 * Magento so they run everywhere in under a second:
 *
 *  1. <update> only touches ids owned by modules this one cannot exist without — Reports itself
 *     and Nebula. Anything else is re-declared under our own id.
 *  2. Every <add> that borrows another module's screen (its `module` attribute is not ours and
 *     not Reports') declares `dependsOnModule` for that module, so the item disappears cleanly
 *     instead of pointing at a route that is gone.
 */
class MenuStaysUpWithOptionalModulesDisabledTest extends TestCase
{
    private const ALWAYS_PRESENT = ['Magento_Reports', 'Magento_Backend', 'Nebula_Reports'];

    private \SimpleXMLElement $menu;

    protected function setUp(): void
    {
        $path = dirname(__DIR__, 3) . '/etc/adminhtml/menu.xml';
        $xml = simplexml_load_file($path);
        self::assertNotFalse($xml, 'menu.xml must parse');
        $this->menu = $xml->menu;
    }

    public function testUpdatesOnlyTouchIdsOfModulesThatAreAlwaysInstalled(): void
    {
        $offenders = [];
        foreach ($this->menu->update as $update) {
            $id = (string) $update['id'];
            $owner = explode('::', $id, 2)[0];
            if (!in_array($owner, self::ALWAYS_PRESENT, true)) {
                $offenders[] = $id;
            }
        }

        self::assertSame(
            [],
            $offenders,
            'An <update> on an id owned by an optional module fatals the whole admin when that module '
            . 'is disabled. Remove the original and <add> a copy under a Nebula_Reports id with '
            . 'dependsOnModule instead.'
        );
    }

    public function testBorrowedScreensDeclareTheModuleTheyDependOn(): void
    {
        $offenders = [];
        foreach ($this->menu->add as $add) {
            $module = (string) $add['module'];
            $dependsOn = (string) $add['dependsOnModule'];
            if ($module !== '' && !in_array($module, self::ALWAYS_PRESENT, true) && $dependsOn !== $module) {
                $offenders[] = (string) $add['id'] . ' (module=' . $module . ', dependsOnModule=' . $dependsOn . ')';
            }
        }

        self::assertSame(
            [],
            $offenders,
            'An <add> that borrows another module\'s screen must declare dependsOnModule for it, so the '
            . 'item hides when that module is disabled rather than linking to a route that is gone.'
        );
    }

    public function testEveryForeignIdThatIsRemovedIsReAddedUnderOurOwn(): void
    {
        $added = [];
        foreach ($this->menu->add as $add) {
            $added[] = (string) $add['id'];
        }

        $missing = [];
        foreach ($this->menu->remove as $remove) {
            $id = (string) $remove['id'];
            [$owner, $suffix] = explode('::', $id, 2);
            if (in_array($owner, self::ALWAYS_PRESENT, true)) {
                continue; // Reports' own groups are removed and rebuilt by design.
            }
            if (!in_array('Nebula_Reports::' . $suffix, $added, true)) {
                $missing[] = $id;
            }
        }

        self::assertSame([], $missing, 'A borrowed item that is removed must come back under Nebula_Reports::<same suffix>.');
    }
}
