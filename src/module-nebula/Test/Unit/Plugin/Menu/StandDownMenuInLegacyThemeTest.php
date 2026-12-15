<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\Plugin\Menu;

use Magento\Backend\Model\Menu\Config\Converter;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use PHPUnit\Framework\TestCase;
use Nebula\Core\Api\V1\AdminThemeStateInterface;
use Nebula\Core\Plugin\Menu\StandDownMenuInLegacyTheme;

/**
 * The oracle is the command list, because that is the mechanism: what survives here is what the
 * menu builder is asked to do, and asserting a rendered menu would need an ACL, a user and a
 * layout to say the same thing less precisely.
 *
 * Two fixtures under `_files` stand in for the estate: a Nebula module that removes two stock
 * entries, and a third party that removes one of its own. Telling those two apart is the whole
 * job — a removal carries no module attribute, so it is attributed by reading the menu files back.
 */
class StandDownMenuInLegacyThemeTest extends TestCase
{
    private const STOCK_MEDIA = ['type' => 'remove', 'id' => 'Magento_MediaGalleryUi::media'];
    private const FOREIGN_REMOVE = ['type' => 'remove', 'id' => 'Magento_Marketplace::partners'];
    /**
     * The module attribute is `Magento_Cms` ON PURPOSE, and it is the trap this test exists for:
     * a menu add names the module the entry needs, not the one contributing it. Nebula's own
     * entries declare `Magento_Catalog`, `Magento_Cms` and friends, so the first version of this
     * filter matched on module, dropped nothing at all, and left the legacy Content menu showing
     * Nebula's Pages/Blocks/Widgets beside the stock ones it had just restored.
     */
    private const NEBULA_ADD = [
        'type' => 'add',
        'id' => 'Nebula_TestMenu::media',
        'module' => 'Magento_Cms',
    ];
    private const STOCK_ADD = [
        'type' => 'add',
        'id' => 'Magento_Backend::content',
        'module' => 'Magento_Backend',
    ];

    /**
     * #32: the media manager. `Magento_MediaGalleryUi::media` is removed so Nebula's own page can
     * take its place, and under a legacy theme that page is unstyled — so the removal has to go or
     * the merchant has no media manager at all.
     */
    public function testDropsARemovalContributedByANebulaModule(): void
    {
        $result = $this->plugin(nebulaRendering: false)->afterConvert(
            $this->converter(),
            [self::STOCK_MEDIA, self::STOCK_ADD]
        );

        $this->assertSame([self::STOCK_ADD], $result, 'The stock entry comes back by not being removed.');
    }

    /**
     * Dropping every removal in the list would have been one line and would have resurrected
     * entries other extensions took out on purpose.
     */
    public function testKeepsARemovalContributedByAnyoneElse(): void
    {
        $result = $this->plugin(nebulaRendering: false)->afterConvert(
            $this->converter(),
            [self::FOREIGN_REMOVE, self::STOCK_ADD]
        );

        $this->assertSame([self::FOREIGN_REMOVE, self::STOCK_ADD], $result);
    }

    public function testDropsNebulaEntriesAndKeepsEveryoneElses(): void
    {
        $passkey = ['type' => 'add', 'id' => 'Nebula_Passkey::passkeys', 'module' => 'Magento_User'];

        $result = $this->plugin(nebulaRendering: false)->afterConvert(
            $this->converter(),
            [self::NEBULA_ADD, self::STOCK_ADD, $passkey]
        );

        $this->assertSame(
            [self::STOCK_ADD, $passkey],
            $result,
            'Nebula_Passkey ships a feature, not a surface Nebula redraws, so it stays.'
        );
    }

    /**
     * `Menu::add()` throws on a parent that does not exist, and an exception there is an admin with
     * no page rather than an admin with a wrong menu. Nothing in this estate parents under a Nebula
     * id, which is exactly why the guard needs a test — it protects against the install nobody here
     * has seen.
     */
    public function testReadmitsADroppedParentThatSomeoneElseStillPointsAt(): void
    {
        $foreignChild = [
            'type' => 'add',
            'id' => 'Vendor_Module::child',
            'module' => 'Vendor_Module',
            'parent' => 'Nebula_TestMenu::media',
        ];

        $result = $this->plugin(nebulaRendering: false)->afterConvert(
            $this->converter(),
            [self::NEBULA_ADD, $foreignChild]
        );

        $this->assertContains(
            self::NEBULA_ADD,
            $result,
            'A wrong menu is recoverable. A menu that throws is not.'
        );
    }

    public function testChangesNothingWhileNebulaIsRendering(): void
    {
        $list = [self::STOCK_MEDIA, self::NEBULA_ADD, self::STOCK_ADD];

        $this->assertSame($list, $this->plugin(nebulaRendering: true)->afterConvert($this->converter(), $list));
    }

    /**
     * The converter is typed `@return array` and nothing enforces it. A plugin that assumed the
     * shape would turn someone else's contract violation into a fatal inside the admin menu.
     */
    public function testPassesThroughAResultThatIsNotAList(): void
    {
        $this->assertNull($this->plugin(nebulaRendering: false)->afterConvert($this->converter(), null));
    }

    private function plugin(bool $nebulaRendering): StandDownMenuInLegacyTheme
    {
        $themeState = $this->createStub(AdminThemeStateInterface::class);
        $themeState->method('isNebulaRendering')->willReturn($nebulaRendering);

        $registrar = $this->createStub(ComponentRegistrarInterface::class);
        $registrar->method('getPaths')->willReturnCallback(
            static fn(string $type): array => $type === ComponentRegistrar::MODULE
                ? [
                    'Nebula_TestMenu' => __DIR__ . '/_files/Nebula_TestMenu',
                    'Vendor_Other' => __DIR__ . '/_files/Vendor_Other',
                    'Nebula_NoMenuFile' => __DIR__ . '/_files/does-not-exist',
                ]
                : []
        );

        return new StandDownMenuInLegacyTheme($themeState, $registrar);
    }

    private function converter(): Converter
    {
        return $this->createStub(Converter::class);
    }
}
