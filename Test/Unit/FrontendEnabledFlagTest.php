<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The storefront button is hidden per store view through one flag. Layout XML and config XML are
 * not resolved against each other until runtime, so a renamed path in one place silently shows or
 * hides the button everywhere.
 */
class FrontendEnabledFlagTest extends TestCase
{
    private const PATH = 'nebula_passkey/frontend/enabled';

    public function testTheLoginBlockIsGatedByTheFlag(): void
    {
        $layout = $this->read('/../../view/frontend/layout/customer_account_login.xml');

        $this->assertMatchesRegularExpression(
            '#name="nebula\.passkey\.customer\.login"\s+ifconfig="' . self::PATH . '"#',
            $layout
        );
    }

    public function testTheFlagIsOnByDefault(): void
    {
        $config = simplexml_load_string($this->read('/../../etc/config.xml'));

        $this->assertSame('1', (string) $config->default->nebula_passkey->frontend->enabled);
    }

    public function testTheFlagIsSettablePerStoreView(): void
    {
        $system = simplexml_load_string($this->read('/../../etc/adminhtml/system.xml'));
        $fields = $system->xpath('//group[@id="frontend"]/field[@id="enabled"]');

        $this->assertCount(1, $fields);
        $this->assertSame('1', (string) $fields[0]['showInStore']);
    }

    private function read(string $relative): string
    {
        $contents = file_get_contents(__DIR__ . $relative);
        $this->assertIsString($contents);

        return $contents;
    }
}
