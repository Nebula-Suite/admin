<?php

declare(strict_types=1);

namespace Nebula\Roles\Test\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The field-level product ACL must stay bound to the areas where an admin actually exists.
 *
 * ProtectProductAttributes refuses to write a protected attribute unless the CURRENT admin holds
 * the matching resource. That question only has a meaningful answer where there IS a current
 * admin: an admin request (`adminhtml`) or an authenticated API call (`webapi_rest`). Anywhere
 * else — CLI, cron, a data patch, a setup script — Magento's authorization answers false to
 * everything, because there is no subject to authorise rather than because permission was refused.
 *
 * Declared in the GLOBAL etc/di.xml it would therefore block every server-side product write on
 * any install running this module: import scripts, migrations, data patches. It is currently in
 * the two area files and not in the global one, and this test is what keeps it that way, because
 * moving a `<type>` block between di.xml files is a one-line edit that looks harmless and no other
 * gate reads di.xml.
 *
 * This is a structural test over the shipped XML: no object manager, no booted application.
 */
final class PluginAreaBindingTest extends TestCase
{
    private const PLUGIN = 'Nebula\Roles\Plugin\ProtectProductAttributes';

    /** Areas where an authenticated admin exists, so the guard has a subject to ask about. */
    private const AREAS_WITH_AN_ADMIN = ['adminhtml', 'webapi_rest'];

    public function testTheProductAclGuardIsNeverDeclaredGlobally(): void
    {
        $this->assertSame(
            [],
            $this->pluginTargetsIn($this->moduleDir() . '/etc/di.xml'),
            'ProtectProductAttributes is declared in the GLOBAL di.xml. That applies it to CLI, '
            . 'cron and data patches, where there is no admin to authorise, so authorization '
            . 'answers false to everything and every server-side product write is refused. It '
            . 'belongs in the area files only.'
        );
    }

    public function testTheProductAclGuardIsDeclaredInEveryAreaThatHasAnAdmin(): void
    {
        foreach (self::AREAS_WITH_AN_ADMIN as $area) {
            $file = sprintf('%s/etc/%s/di.xml', $this->moduleDir(), $area);

            $this->assertFileExists($file, sprintf('%s has no di.xml.', $area));
            $this->assertNotEmpty(
                $this->pluginTargetsIn($file),
                sprintf(
                    'ProtectProductAttributes is not declared for the %s area. An admin can edit '
                    . 'a protected product field there with no gate at all.',
                    $area
                )
            );
        }
    }

    /**
     * The admin form saves through the model rather than the repository, so the guard needs BOTH
     * hooks in adminhtml. Losing the controller one leaves the product form ungated while every
     * test that only exercises the repository still passes.
     */
    public function testTheAdminAreaGuardsBothTheFormAndTheRepository(): void
    {
        $targets = $this->pluginTargetsIn($this->moduleDir() . '/etc/adminhtml/di.xml');

        $this->assertContains(
            'Magento\Catalog\Controller\Adminhtml\Product\Initialization\Helper',
            $targets,
            'The admin product form calls $product->save(), which no repository plugin sees. '
            . 'Core hooks this helper for the same reason.'
        );
        $this->assertContains('Magento\Catalog\Api\ProductRepositoryInterface', $targets);
    }

    /**
     * @return list<string> the `<type name="...">` each declaration of the plugin sits under
     */
    private function pluginTargetsIn(string $file): array
    {
        if (!is_file($file)) {
            return [];
        }

        $xml = simplexml_load_file($file);
        $this->assertNotFalse($xml, sprintf('%s did not parse.', $file));

        $targets = [];
        foreach ($xml->xpath('//type[plugin]') ?: [] as $type) {
            foreach ($type->xpath('plugin') ?: [] as $plugin) {
                if ((string) $plugin['type'] === self::PLUGIN) {
                    $targets[] = (string) $type['name'];
                }
            }
        }

        return $targets;
    }

    private function moduleDir(): string
    {
        return dirname(__DIR__, 2);
    }
}
