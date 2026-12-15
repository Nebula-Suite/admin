<?php

declare(strict_types=1);

namespace Nebula\ThemeSwitcher\Test\Unit\Helper;

use Magento\Framework\App\Config\ScopeConfigInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\Core\Model\Theme\ThemeLineage;
use RuntimeException;
use Nebula\ThemeSwitcher\Helper\Config;

/**
 * The whole module hangs off three methods, and isNebulaActive() is the one that decides whether
 * an administrator sees the Nebula admin or a legacy one. Its contract has a deliberate asymmetry:
 * an unset value means Nebula, not "no theme", because Nebula is what ForceAdminTheme has already
 * installed by the time this is consulted. That asymmetry is the thing a refactor would lose.
 *
 * The other half of the contract is newer: a registered CHILD of Nebula is Nebula too. The exact
 * comparison this replaced switched every Nebula plugin off the moment a child theme was picked.
 */
class ConfigTest extends TestCase
{
    private const PATH_ENABLED = 'nebula_theme_switcher/general/enabled';
    private const PATH_ACTIVE_THEME = 'nebula_theme_switcher/general/active_theme';

    public function testIsEnabledReadsTheModuleFlagAtDefaultScope(): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->expects($this->once())
            ->method('isSetFlag')
            ->with(self::PATH_ENABLED, ScopeConfigInterface::SCOPE_TYPE_DEFAULT)
            ->willReturn(true);

        $this->assertTrue((new Config($scopeConfig, $this->lineage()))->isEnabled());
    }

    public function testIsEnabledIsFalseWhenTheFlagIsUnset(): void
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('isSetFlag')->willReturn(false);

        $this->assertFalse((new Config($scopeConfig, $this->lineage()))->isEnabled());
    }

    /**
     * The module reads its OWN path rather than the shared
     * admin/system_admin_design/active_theme, so it cannot inherit
     * MageOS_ThemeAdminhtmlSwitcher's default of MageOS/m137-admin-theme. Asserting the path is
     * the point of this test: a change to the constant is silent everywhere else.
     */
    public function testGetActiveThemeReadsTheModulesOwnPathNotTheSharedOne(): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->expects($this->once())
            ->method('getValue')
            ->with(self::PATH_ACTIVE_THEME, ScopeConfigInterface::SCOPE_TYPE_DEFAULT)
            ->willReturn('Magento/backend');

        $this->assertSame('Magento/backend', (new Config($scopeConfig, $this->lineage()))->getActiveTheme());
    }

    public function testGetActiveThemeCoercesAnUnsetValueToTheEmptyString(): void
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn(null);

        $this->assertSame('', (new Config($scopeConfig, $this->lineage()))->getActiveTheme());
    }

    #[DataProvider('nebulaActiveProvider')]
    public function testIsNebulaActive(?string $configured, bool $expected, string $because): void
    {
        $scopeConfig = $this->enabledScopeConfig($configured);

        $config = new Config($scopeConfig, $this->lineage(descendant: false));

        $this->assertSame($expected, $config->isNebulaActive(), $because);
    }

    public function testADisabledModuleAnswersNebulaWhateverTheFieldStillHolds(): void
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('isSetFlag')->willReturn(false);
        $scopeConfig->method('getValue')->willReturn('Magento/backend');
        $lineage = $this->createMock(ThemeLineage::class);
        $lineage->expects(self::never())->method('isDescendant');

        $this->assertTrue(
            (new Config($scopeConfig, $lineage))->isNebulaActive(),
            'A disabled switcher overrides nothing, so Nebula renders. Six plugins gate on this '
            . 'method without checking the flag themselves; a stale legacy value here stripped the '
            . 'bundles out from under a Nebula page.'
        );
    }

    public function testARegisteredChildOfNebulaIsNebula(): void
    {
        $scopeConfig = $this->enabledScopeConfig('Acme/Admin');

        $this->assertTrue(
            (new Config($scopeConfig, $this->lineage(descendant: true)))->isNebulaActive(),
            'A child renders through Nebula\'s fallback chain and needs every Nebula plugin the '
            . 'parent needs. Answering false here is what left Nebula\'s shell around stock grids.'
        );
    }

    public function testThePackagedThemeIsNeverLookedUp(): void
    {
        $scopeConfig = $this->enabledScopeConfig('Nebula/backend');
        $lineage = $this->createMock(ThemeLineage::class);
        $lineage->expects(self::never())->method('isDescendant');

        $this->assertTrue((new Config($scopeConfig, $lineage))->isNebulaActive());
    }

    public function testAFailedLookupKeepsTheExactMatchAnswer(): void
    {
        $scopeConfig = $this->enabledScopeConfig('Acme/Admin');
        $lineage = $this->createStub(ThemeLineage::class);
        $lineage->method('isDescendant')->willThrowException(new RuntimeException('no theme table'));

        $this->assertFalse(
            (new Config($scopeConfig, $lineage))->isNebulaActive(),
            'Nothing can be verified, so an unknown path is not promoted to Nebula.'
        );
    }

    public function testTheLookupHappensOncePerPath(): void
    {
        $scopeConfig = $this->enabledScopeConfig('Acme/Admin');
        $lineage = $this->createMock(ThemeLineage::class);
        $lineage->expects(self::once())->method('isDescendant')->willReturn(true);
        $config = new Config($scopeConfig, $lineage);

        // Some twenty plugins ask per request.
        $config->isNebulaActive();
        $config->isNebulaActive();
        $this->assertTrue($config->isNebulaActive());
    }

    /**
     * @return array<string, array{0: ?string, 1: bool, 2: string}>
     */
    public static function nebulaActiveProvider(): array
    {
        return [
            'never configured' => [
                null,
                true,
                'An install that has never touched this setting is running Nebula, because '
                . 'ForceAdminTheme put it there. Reading null as "not Nebula" would switch every '
                . 'such install to a legacy theme on upgrade.',
            ],
            'explicitly cleared' => [
                '',
                true,
                'Clearing the field is how an administrator goes back to the default, which is '
                . 'Nebula.',
            ],
            'set to Nebula' => ['Nebula/backend', true, 'The literal Nebula theme path.'],
            'set to a legacy theme' => [
                'Magento/backend',
                false,
                'The only case where the plugin is allowed to override the forced theme.',
            ],
            'set to the other legacy theme' => [
                'MageOS/m137-admin-theme',
                false,
                'The theme whose default the separate config path exists to avoid inheriting.',
            ],
            'a near miss on the Nebula path' => [
                'Qoliber/nebula',
                false,
                'Theme paths are case sensitive in Magento. A comparison loosened to a case '
                . 'insensitive one would make this pass and would be wrong.',
            ],
        ];
    }

    private function lineage(bool $descendant = false): ThemeLineage
    {
        $lineage = $this->createStub(ThemeLineage::class);
        $lineage->method('isDescendant')->willReturn($descendant);

        return $lineage;
    }

    private function enabledScopeConfig(?string $activeTheme): ScopeConfigInterface
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('isSetFlag')->willReturn(true);
        $scopeConfig->method('getValue')->willReturn($activeTheme);

        return $scopeConfig;
    }
}
