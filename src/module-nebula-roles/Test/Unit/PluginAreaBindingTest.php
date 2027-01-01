<?php

declare(strict_types=1);

namespace Nebula\Roles\Test\Unit;

use Nebula\Form\Model\Field\FieldAclGuard;
use Nebula\Roles\Model\ActingUser;
use Nebula\Roles\Plugin\ProtectProductAttributes;
use Nebula\Roles\Plugin\ProtectProductPriceRows;
use Nebula\Roles\Plugin\RunJobAsItsUser;
use PHPUnit\Framework\TestCase;

/**
 * The checks on a product save are declared for every area, because queued jobs run in the global area
 * and the web APIs each have one of their own. That is only safe while they ask ActingUser who is
 * saving: Magento's authorization answers false to everything when nobody is signed in, which would
 * refuse every script, cron job and data patch.
 *
 * A structural test over the shipped files: no object manager, no booted application.
 */
final class PluginAreaBindingTest extends TestCase
{
    public function testTheProductCheckHoldsInEveryArea(): void
    {
        self::assertSame(
            ['Magento\Catalog\Api\ProductRepositoryInterface'],
            $this->targetsOf(ProtectProductAttributes::class, 'etc/di.xml')
        );
    }

    /**
     * The admin form saves through the model, which no repository plugin sees.
     */
    public function testTheAdminFormHasACheckOfItsOwn(): void
    {
        self::assertSame(
            ['Magento\Catalog\Controller\Adminhtml\Product\Initialization\Helper'],
            $this->targetsOf(ProtectProductAttributes::class, 'etc/adminhtml/di.xml')
        );
        self::assertSame(
            [
                'Magento\Catalog\Controller\Adminhtml\Product\Initialization\Helper',
                'Magento\Catalog\Model\Product\TypeTransitionManager',
            ],
            $this->targetsOf(ProtectProductPriceRows::class, 'etc/adminhtml/di.xml')
        );
    }

    public function testQueuedJobsRunAsTheUserWhoQueuedThem(): void
    {
        self::assertSame(
            [
                'Magento\AsynchronousOperations\Model\OperationProcessor',
                'Magento\Catalog\Model\Attribute\Backend\Consumer',
            ],
            $this->targetsOf(RunJobAsItsUser::class, 'etc/di.xml')
        );
        self::assertSame(
            [ActingUser::class],
            array_map(strval(...), $this->xml('etc/di.xml')->xpath(
                sprintf('//type[@name="%s"]/arguments/argument[@name="authorization"]', FieldAclGuard::class)
            ) ?: [])
        );
    }

    /**
     * Everything declared globally that asks for a permission has to let a save without a user pass.
     */
    public function testEveryGlobalCheckAsksWhoIsSaving(): void
    {
        $unaware = [];
        foreach ($this->xml('etc/di.xml')->xpath('//plugin/@type') ?: [] as $type) {
            if (!$this->asksForTheActingUser((string) $type)) {
                $unaware[] = (string) $type;
            }
        }

        self::assertSame([], array_values(array_unique($unaware)));
    }

    /**
     * @param string $class a class of this module
     */
    private function asksForTheActingUser(string $class): bool
    {
        if ($class === ActingUser::class) {
            return true;
        }

        foreach ((new \ReflectionClass($class))->getConstructor()?->getParameters() ?? [] as $parameter) {
            $type = (string) $parameter->getType();
            if (str_starts_with($type, 'Nebula\Roles\\') && $this->asksForTheActingUser($type)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string> the types the plugin is declared on
     */
    private function targetsOf(string $plugin, string $file): array
    {
        return array_map(
            strval(...),
            $this->xml($file)->xpath(sprintf('//type[plugin/@type="%s"]/@name', $plugin)) ?: []
        );
    }

    private function xml(string $file): \SimpleXMLElement
    {
        $xml = simplexml_load_file(dirname(__DIR__, 2) . '/' . $file);
        self::assertNotFalse($xml, sprintf('%s did not parse.', $file));

        return $xml;
    }
}
