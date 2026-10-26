<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Test\Unit\Model\Vars;

use PHPUnit\Framework\TestCase;
use Nebula\EmailTemplateEditor\Model\Vars\SampleDataProvider;

class SampleDataProviderTest extends TestCase
{
    private SampleDataProvider $provider;

    protected function setUp(): void
    {
        $this->provider = new SampleDataProvider();
    }

    public function testProvideNeverEmptyForEachKnownEntityType(): void
    {
        $entityTypes = [
            'order',
            'invoice',
            'shipment',
            'creditmemo',
            'customer_account_new',
            'customer_password_reset',
        ];

        foreach ($entityTypes as $entityType) {
            $vars = $this->provider->provide(['entityType' => $entityType]);

            self::assertNotEmpty($vars, sprintf('Expected non-empty sample vars for "%s".', $entityType));
            self::assertArrayHasKey('store_name', $vars);
        }
    }

    public function testProvideNeverEmptyForUnknownOrMissingEntityType(): void
    {
        self::assertNotEmpty($this->provider->provide([]));
        self::assertNotEmpty($this->provider->provide(['entityType' => 'something_unregistered']));
    }

    public function testProvideIncludesOrderSpecificPresets(): void
    {
        $vars = $this->provider->provide(['entityType' => 'order']);

        self::assertArrayHasKey('order', $vars);
        self::assertSame('100000001', $vars['order']['increment_id']);
        self::assertArrayHasKey('formattedBillingAddress', $vars);
    }

    public function testProvideParsesVarsCatalogAndFillsMissingPaths(): void
    {
        $vars = $this->provider->provide([
            'entityType' => 'order',
            'origTemplateVariables' => json_encode([
                'var custom.greeting' => 'Greeting',
                'var custom.customer_email' => 'Customer Email',
            ]),
        ]);

        self::assertSame('Greeting', $vars['custom']['greeting']);
        self::assertSame('jane.doe@example.com', $vars['custom']['customer_email']);
    }

    public function testProvideDoesNotOverwriteAnExistingPresetPath(): void
    {
        $vars = $this->provider->provide([
            'entityType' => 'order',
            'origTemplateVariables' => json_encode([
                'var order.increment_id' => 'Order #',
            ]),
        ]);

        // The order preset already covers order.increment_id with a
        // deliberately realistic value; the catalog entry must not clobber it.
        self::assertSame('100000001', $vars['order']['increment_id']);
    }

    public function testProvideSkipsMethodCallAndThisDirectives(): void
    {
        $vars = $this->provider->provide([
            'entityType' => 'order',
            'origTemplateVariables' => json_encode([
                'var this.getSomething()' => 'Ignored method call',
                'var this.something' => 'Ignored this-scoped var',
            ]),
        ]);

        self::assertArrayNotHasKey('this', $vars);
    }

    public function testProvideAcceptsCatalogAsArrayOrJsonString(): void
    {
        $fromArray = $this->provider->provide([
            'entityType' => 'order',
            'origTemplateVariables' => ['var custom.foo' => 'Foo'],
        ]);
        $fromJson = $this->provider->provide([
            'entityType' => 'order',
            'origTemplateVariables' => json_encode(['var custom.foo' => 'Foo']),
        ]);

        self::assertSame('Foo', $fromArray['custom']['foo']);
        self::assertSame('Foo', $fromJson['custom']['foo']);
    }
}
