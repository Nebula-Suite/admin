<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Test\Unit\Model\Preview;

use Magento\Email\Model\TemplateFactory;
use Magento\Framework\AuthorizationInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\EmailTemplateEditor\Model\EntityType\TemplateEntityTypes;
use Nebula\EmailTemplateEditor\Model\Preview\OverrideVarsMerger;
use Nebula\EmailTemplateEditor\Model\Preview\PreviewVarsResolver;
use Nebula\EmailTemplateEditor\Model\Vars\RecordVarsProvider;
use Nebula\EmailTemplateEditor\Model\Vars\SampleDataProvider;

/**
 * @see PreviewVarsResolver
 */
class PreviewVarsResolverTest extends TestCase
{
    private TemplateFactory&MockObject $templateFactory;
    private SampleDataProvider&MockObject $sampleDataProvider;
    private RecordVarsProvider&MockObject $recordVarsProvider;
    private TemplateEntityTypes&MockObject $entityTypes;
    private AuthorizationInterface&MockObject $authorization;
    private LoggerInterface&MockObject $logger;
    private PreviewVarsResolver $resolver;

    protected function setUp(): void
    {
        $this->templateFactory = $this->createMock(TemplateFactory::class);
        $this->sampleDataProvider = $this->createMock(SampleDataProvider::class);
        $this->recordVarsProvider = $this->createMock(RecordVarsProvider::class);
        $this->entityTypes = $this->createMock(TemplateEntityTypes::class);
        $this->authorization = $this->createMock(AuthorizationInterface::class);
        $this->logger = $this->createMock(LoggerInterface::class);

        $this->resolver = new PreviewVarsResolver(
            $this->templateFactory,
            $this->sampleDataProvider,
            $this->recordVarsProvider,
            $this->entityTypes,
            // Real merger: verifies overrides genuinely apply, not just that a
            // collaborator was called. It has no dependencies of its own.
            new OverrideVarsMerger(),
            $this->authorization,
            $this->logger
        );
    }

    /**
     * The HARD SAFETY RULE: a SEND (allowRecord=false) must NEVER load a real
     * record, even with a fully valid varsMode=record + recordId + entityType +
     * ACL — it always falls back to sample data.
     */
    public function testAllowRecordFalseNeverLoadsARecordEvenWhenEverythingIsPresent(): void
    {
        $this->recordVarsProvider->expects(self::never())->method('provide');
        // ACL is never even consulted on the send path.
        $this->authorization->expects(self::never())->method('isAllowed');
        $this->sampleDataProvider->method('provide')->willReturn(['store_name' => 'Demo']);

        [$vars, $entityType] = $this->resolver->resolve([
            'templateId' => null,
            'entityType' => 'order',
            'varsMode' => 'record',
            'recordId' => '100000001',
            'storeId' => 1,
        ], allowRecord: false);

        self::assertSame(['store_name' => 'Demo'], $vars);
        self::assertSame('order', $entityType);
    }

    public function testAllowRecordTrueLoadsTheRecordWhenAuthorizedAndResolvable(): void
    {
        $this->entityTypes->method('aclResource')->with('order')->willReturn('Magento_Sales::sales_order');
        $this->authorization->method('isAllowed')->with('Magento_Sales::sales_order')->willReturn(true);
        $this->recordVarsProvider->expects(self::once())
            ->method('provide')
            ->with('order', '100000001', 1)
            ->willReturn(['order' => ['increment_id' => '100000001']]);
        // Sample must NOT be used when a record resolved.
        $this->sampleDataProvider->expects(self::never())->method('provide');

        [$vars, $entityType] = $this->resolver->resolve([
            'templateId' => null,
            'entityType' => 'order',
            'varsMode' => 'record',
            'recordId' => '100000001',
            'storeId' => 1,
        ], allowRecord: true);

        self::assertSame(['order' => ['increment_id' => '100000001']], $vars);
        self::assertSame('order', $entityType);
    }

    public function testFromRecordIsTrueOnlyWhenARealRecordLoaded(): void
    {
        $this->entityTypes->method('aclResource')->willReturn(null);
        $this->recordVarsProvider->method('provide')
            ->willReturnCallback(static fn (string $type, string $id): array => $id === '7' ? ['order_id' => 7] : []);
        $this->sampleDataProvider->method('provide')->willReturn(['order' => ['increment_id' => '100000001']]);

        $body = ['templateId' => null, 'entityType' => 'order', 'varsMode' => 'record', 'storeId' => 1];

        self::assertTrue($this->resolver->resolve($body + ['recordId' => '7'], allowRecord: true)[3]);
        self::assertFalse($this->resolver->resolve($body + ['recordId' => '8'], allowRecord: true)[3]);
        self::assertFalse($this->resolver->resolve($body + ['recordId' => null], allowRecord: true)[3]);
    }

    public function testAllowRecordTrueButAclDeniedFallsBackToSampleAndNeverLoadsRecord(): void
    {
        $this->entityTypes->method('aclResource')->with('order')->willReturn('Magento_Sales::sales_order');
        $this->authorization->method('isAllowed')->with('Magento_Sales::sales_order')->willReturn(false);
        $this->recordVarsProvider->expects(self::never())->method('provide');
        $this->sampleDataProvider->method('provide')->willReturn(['store_name' => 'Demo']);

        [$vars] = $this->resolver->resolve([
            'templateId' => null,
            'entityType' => 'order',
            'varsMode' => 'record',
            'recordId' => '100000001',
            'storeId' => 1,
        ], allowRecord: true);

        self::assertSame(['store_name' => 'Demo'], $vars);
    }

    public function testSampleFallbackWhenRecordProviderReturnsEmpty(): void
    {
        $this->entityTypes->method('aclResource')->willReturn(null);
        $this->recordVarsProvider->method('provide')->willReturn([]);
        $this->sampleDataProvider->expects(self::once())
            ->method('provide')
            ->willReturn(['store_name' => 'Demo']);

        [$vars] = $this->resolver->resolve([
            'templateId' => null,
            'entityType' => 'order',
            'varsMode' => 'record',
            'recordId' => '999',
            'storeId' => 1,
        ], allowRecord: true);

        self::assertSame(['store_name' => 'Demo'], $vars);
    }

    public function testSampleModeUsesSampleDataAndNeverLoadsRecord(): void
    {
        $this->recordVarsProvider->expects(self::never())->method('provide');
        $this->sampleDataProvider->method('provide')->willReturn(['store_name' => 'Demo']);

        [$vars] = $this->resolver->resolve([
            'templateId' => null,
            'entityType' => 'order',
            'varsMode' => 'sample',
            'recordId' => null,
            'storeId' => 1,
        ], allowRecord: true);

        self::assertSame(['store_name' => 'Demo'], $vars);
    }

    /** Overrides are layered on top of the resolved vars in both modes (here: sample). */
    public function testOverridesAreAppliedOverSampleVars(): void
    {
        $this->sampleDataProvider->method('provide')->willReturn(['order_data' => ['is_not_virtual' => true]]);

        [$vars] = $this->resolver->resolve([
            'templateId' => null,
            'entityType' => 'order',
            'varsMode' => 'sample',
            'overrideVars' => ['is_vip' => true, 'order_data.is_not_virtual' => false],
        ], allowRecord: false);

        self::assertTrue($vars['is_vip'], 'a new override scalar must be set');
        self::assertFalse($vars['order_data']['is_not_virtual'], 'an override must overwrite the sample value');
    }

    /** Overrides are applied on the record path too (allowRecord=true, record resolved). */
    public function testOverridesAreAppliedOverRecordVars(): void
    {
        $this->entityTypes->method('aclResource')->willReturn(null);
        $this->recordVarsProvider->method('provide')->willReturn(['order' => ['increment_id' => '100000001']]);

        [$vars] = $this->resolver->resolve([
            'templateId' => null,
            'entityType' => 'order',
            'varsMode' => 'record',
            'recordId' => '100000001',
            'overrideVars' => ['is_vip' => true],
        ], allowRecord: true);

        self::assertSame('100000001', $vars['order']['increment_id']);
        self::assertTrue($vars['is_vip']);
    }

    /** The entity type is resolved from orig_template_code only when the body carries none. */
    public function testEntityTypeResolvedFromBodyTakesPrecedence(): void
    {
        $this->entityTypes->expects(self::never())->method('resolve');
        $this->sampleDataProvider->method('provide')->willReturn([]);

        [, $entityType] = $this->resolver->resolve([
            'templateId' => null,
            'entityType' => 'invoice',
            'varsMode' => 'sample',
        ], allowRecord: false);

        self::assertSame('invoice', $entityType);
    }
}
