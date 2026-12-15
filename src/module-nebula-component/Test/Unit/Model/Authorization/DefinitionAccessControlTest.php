<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit\Model\Authorization;

use Magento\Framework\AuthorizationInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\Component\Model\Authorization\DefinitionAccessControl;

/**
 * Covers the default-deny ACL behaviour (review F1).
 *
 * A definition that omits `acl` is denied outright rather than falling back to a
 * broad "any authenticated admin" resource. Authorization is only consulted once
 * an explicit, non-empty acl is present — a missing acl fails closed without even
 * reaching AuthorizationInterface.
 */
class DefinitionAccessControlTest extends TestCase
{
    public function testReturnsTrueWhenDefinitionAclIsAllowed(): void
    {
        $auth = $this->createMock(AuthorizationInterface::class);
        $auth->expects($this->once())
            ->method('isAllowed')
            ->with('Magento_Catalog::products')
            ->willReturn(true);

        $sut = new DefinitionAccessControl($auth);
        $this->assertTrue($sut->isAllowed(['acl' => 'Magento_Catalog::products']));
    }

    public function testReturnsFalseWhenAuthorizationDenies(): void
    {
        $auth = $this->createStub(AuthorizationInterface::class);
        $auth->method('isAllowed')->willReturn(false);

        $sut = new DefinitionAccessControl($auth);
        $this->assertFalse($sut->isAllowed(['acl' => 'Magento_Catalog::products']));
    }

    public function testMissingAclIsDeniedByDefaultWithoutConsultingAuthorization(): void
    {
        $auth = $this->createMock(AuthorizationInterface::class);
        $auth->expects($this->never())->method('isAllowed');

        $sut = new DefinitionAccessControl($auth);
        $this->assertFalse($sut->isAllowed([]));
    }

    public function testEmptyStringAclIsDeniedByDefaultWithoutConsultingAuthorization(): void
    {
        $auth = $this->createMock(AuthorizationInterface::class);
        $auth->expects($this->never())->method('isAllowed');

        $sut = new DefinitionAccessControl($auth);
        $this->assertFalse($sut->isAllowed(['acl' => '']));
    }

    public function testMissingAclLogsADiagnosticNamingTheDefinition(): void
    {
        $auth = $this->createMock(AuthorizationInterface::class);
        $auth->expects($this->never())->method('isAllowed');

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('warning')
            ->with($this->stringContains('acme_widget_grid'));

        $sut = new DefinitionAccessControl($auth, $logger);
        $this->assertFalse($sut->isAllowed(['id' => 'acme_widget_grid']));
    }

    public function testPresentAclDelegatesAndDoesNotLog(): void
    {
        $auth = $this->createMock(AuthorizationInterface::class);
        $auth->expects($this->once())
            ->method('isAllowed')
            ->with('Magento_Catalog::products')
            ->willReturn(true);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('warning');

        $sut = new DefinitionAccessControl($auth, $logger);
        $this->assertTrue($sut->isAllowed([
            'id' => 'acme_widget_grid',
            'acl' => 'Magento_Catalog::products',
        ]));
    }
}
