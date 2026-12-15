<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Test\Unit\Plugin;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\Layout\Element;
use Magento\Framework\View\Layout\Reader\Context;
use Magento\Framework\View\Layout\Reader\UiComponent;
use Magento\Framework\View\Layout\ScheduledStructure;
use Nebula\Component\Api\V1\DefinitionResolverInterface;
use Nebula\Core\Api\V1\AdminThemeStateInterface;
use Nebula\UiBridge\Cache\Type\UiBridge as UiBridgeCache;
use Nebula\UiBridge\Engine\DefinitionInspector;
use Nebula\UiBridge\Exception\MissingAclException;
use Nebula\UiBridge\Exception\UnsupportedFieldsException;
use Nebula\UiBridge\Plugin\UiComponentDispatcher;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/** Components the bridge cannot convert by design must not flood the error log; real failures must. */
class UiComponentDispatcherTest extends TestCase
{
    /**
     * @return array{0: string, 1: \Throwable}[]
     */
    public static function expectedFailures(): array
    {
        return [
            'missing ACL' => ['product_form', new MissingAclException(__('The UI component must declare an ACL resource before conversion.'))],
            'unsupported fields' => ['sales_order_view_invoice_grid', new UnsupportedFieldsException('Unsupported UI component fields: listing_top > export_button')],
        ];
    }

    #[DataProvider('expectedFailures')]
    public function testExpectedFailureIsNotLoggedAsError(string $name, \Throwable $failure): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('error');
        $logger->expects($this->atLeastOnce())->method('debug');

        $this->interpret($name, $failure, $logger);
    }

    public function testUnexpectedFailureStillLogsError(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->atLeastOnce())->method('error');

        $this->interpret('broken_grid', new \RuntimeException('database gone'), $logger);
    }

    public function testUnexpectedLocalizedFailureStillLogsError(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->atLeastOnce())->method('error');

        $this->interpret('broken_form', new LocalizedException(__('boom')), $logger);
    }

    public function testExpectedFailureIsLoggedOncePerComponentUntilCacheCleaned(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->exactly(2))->method('debug');
        $store = [];
        $cache = $this->createStub(UiBridgeCache::class);
        $cache->method('load')->willReturnCallback(static function (string $id) use (&$store) {
            return $store[$id] ?? false;
        });
        $cache->method('save')->willReturnCallback(static function (string $data, string $id) use (&$store): bool {
            $store[$id] = $data;
            return true;
        });
        $failure = new UnsupportedFieldsException('Unsupported UI component fields: listing_top > export_button');

        $this->interpret('sales_order_view_invoice_grid', $failure, $logger, $cache);
        $this->interpret('sales_order_view_invoice_grid', $failure, $logger, $cache);
        $this->interpret('sales_order_view_shipment_grid', $failure, $logger, $cache);
    }

    private function interpret(string $name, \Throwable $failure, LoggerInterface $logger, ?UiBridgeCache $cache = null): void
    {
        $scope = $this->createStub(ScopeConfigInterface::class);
        $scope->method('isSetFlag')->willReturn(true);
        $resolver = $this->createStub(DefinitionResolverInterface::class);
        $resolver->method('resolve')->willThrowException($failure);
        $theme = $this->createStub(AdminThemeStateInterface::class);
        $theme->method('isNebulaRendering')->willReturn(true);

        $element = new Element('<uiComponent name="' . $name . '"/>');
        $structure = $this->createStub(ScheduledStructure::class);
        $structure->method('getStructureElement')->willReturn(null);
        $structure->method('getStructureElementData')->willReturn([]);
        $context = $this->createStub(Context::class);
        $context->method('getScheduledStructure')->willReturn($structure);
        $subject = $this->createStub(UiComponent::class);

        $plugin = new UiComponentDispatcher($scope, $resolver, $this->createStub(DefinitionInspector::class), $logger, $theme, $cache ?? $this->createStub(UiBridgeCache::class));
        $plugin->aroundInterpret($subject, static fn () => $subject, $context, $element);
    }
}
