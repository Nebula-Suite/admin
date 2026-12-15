<?php

declare(strict_types=1);

namespace Nebula\Roles\Test\Unit\Plugin;

use Magento\CatalogImportExport\Model\Import\Product as ImportProduct;
use Magento\Framework\AuthorizationInterface;
use Magento\ImportExport\Model\Import;
use Nebula\Roles\Plugin\RequireProductAclForImportDelete;
use PHPUnit\Framework\TestCase;

class RequireProductAclForImportDeleteTest extends TestCase
{
    private function subject(string $behavior, int $errors): ImportProduct
    {
        $subject = $this->createMock(ImportProduct::class);
        $subject->method('getBehavior')->willReturn($behavior);
        $subject->expects($this->exactly($errors))->method('addRowError');

        return $subject;
    }

    private function plugin(bool $allowed): RequireProductAclForImportDelete
    {
        $authorization = $this->createMock(AuthorizationInterface::class);
        $authorization->method('isAllowed')->with('Magento_Catalog::products')->willReturn($allowed);

        return new RequireProductAclForImportDelete($authorization);
    }

    public function testDeleteImportIsAllowedWithProductAccess(): void
    {
        $this->assertTrue(
            $this->plugin(true)->afterValidateRow($this->subject(Import::BEHAVIOR_DELETE, 0), true, ['sku' => 'A'], 0)
        );
    }

    public function testDeleteImportFailsEveryRowWithoutProductAccess(): void
    {
        $subject = $this->subject(Import::BEHAVIOR_DELETE, 2);
        $plugin = $this->plugin(false);

        $this->assertFalse($plugin->afterValidateRow($subject, true, ['sku' => 'A'], 0));
        $this->assertFalse($plugin->afterValidateRow($subject, true, ['sku' => 'B'], 1));
    }

    public function testReplaceImportNeedsProductAccessToo(): void
    {
        $this->assertFalse(
            $this->plugin(false)->afterValidateRow($this->subject(Import::BEHAVIOR_REPLACE, 1), true, ['sku' => 'A'], 0)
        );
        $this->assertTrue(
            $this->plugin(true)->afterValidateRow($this->subject(Import::BEHAVIOR_REPLACE, 0), true, ['sku' => 'A'], 0)
        );
    }

    public function testAppendIsNotAskedAboutDeleting(): void
    {
        $this->assertTrue(
            $this->plugin(false)->afterValidateRow($this->subject(Import::BEHAVIOR_APPEND, 0), true, ['sku' => 'A'], 0)
        );
    }

    public function testRowRejectedByCoreStaysRejectedWithoutASecondError(): void
    {
        $this->assertFalse(
            $this->plugin(false)->afterValidateRow($this->subject(Import::BEHAVIOR_DELETE, 0), false, ['sku' => 'A'], 0)
        );
    }
}
