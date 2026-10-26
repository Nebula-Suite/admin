<?php

declare(strict_types=1);

namespace Nebula\Grid\Test\Unit\Controller\Adminhtml\Grid;

use Magento\Framework\App\RequestInterface;
use PHPUnit\Framework\TestCase;
use Nebula\Grid\Controller\Adminhtml\Grid\Export;

/**
 * Pins which request param names the grid to export.
 *
 * The route used to call it `id`, which collided with the scope param of a
 * record-scoped grid — `dataSource.config.scope` binds a grid to a parent
 * record by request param, and on a report drill-down that param is `id`
 * (reviews for product 42). The scope value had nowhere to go, so the export
 * came back empty. OPEN-WAVES D14.
 *
 * Reflection, following ExportCsvCellTest next door: this is a two-line reader
 * and building FileFactory + DataProviderResolver + DefinitionResolver to reach
 * it through execute() would be far more test than behaviour.
 */
class ExportGridIdTest extends TestCase
{
    /**
     * @param array<string, string> $params
     */
    private function resolve(array $params): string
    {
        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(
            static fn (string $key, mixed $default = null): mixed => $params[$key] ?? $default
        );

        $rc = new \ReflectionClass(Export::class);
        $instance = $rc->newInstanceWithoutConstructor();

        // The controller reads the request through Action::getRequest(), which
        // reads the protected _request set by the Context it never got here.
        $prop = new \ReflectionProperty(\Magento\Framework\App\Action\AbstractAction::class, '_request');
        $prop->setValue($instance, $request);

        $method = $rc->getMethod('resolveGridId');

        return (string) $method->invoke($instance);
    }

    public function testReadsGridId(): void
    {
        $this->assertSame('admin_user_listing', $this->resolve(['grid_id' => 'admin_user_listing']));
    }

    /** An export URL bookmarked before the rename still resolves. */
    public function testFallsBackToIdWhenGridIdIsAbsent(): void
    {
        $this->assertSame('admin_user_listing', $this->resolve(['id' => 'admin_user_listing']));
    }

    /**
     * The ordering is the entire fix. A scoped grid sends both, and `id` is the
     * *record* — reading it as the grid name would resolve a definition called
     * "1434", fail, and hand back the generic "Export failed."
     */
    public function testGridIdWinsWhenBothArePresent(): void
    {
        $this->assertSame(
            'report_review_detail',
            $this->resolve(['grid_id' => 'report_review_detail', 'id' => '1434'])
        );
    }

    public function testEmptyGridIdFallsBackRatherThanWinning(): void
    {
        $this->assertSame('report_review_detail', $this->resolve(['grid_id' => '', 'id' => 'report_review_detail']));
    }

    public function testNeitherParamYieldsEmptyString(): void
    {
        $this->assertSame('', $this->resolve([]));
    }
}
