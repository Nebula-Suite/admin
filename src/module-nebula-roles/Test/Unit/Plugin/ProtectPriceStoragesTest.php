<?php

declare(strict_types=1);

namespace Nebula\Roles\Test\Unit\Plugin;

use Magento\Authorization\Model\UserContextInterface;
use Magento\Framework\Exception\AuthorizationException;
use Nebula\Form\Model\Field\FieldAclGuard;
use Nebula\Roles\Plugin\ProtectPriceStorages;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProtectPriceStoragesTest extends TestCase
{
    /**
     * @return array<string, array{0: string}>
     */
    public static function writes(): array
    {
        return ['update' => ['beforeUpdate'], 'replace' => ['beforeReplace'], 'delete' => ['beforeDelete']];
    }

    #[DataProvider('writes')]
    public function testRefusesWithoutThePriceRight(string $method): void
    {
        $this->expectException(AuthorizationException::class);

        $this->plugin(5, false)->$method(new \stdClass(), []);
    }

    #[DataProvider('writes')]
    public function testAllowsWithThePriceRight(string $method): void
    {
        $this->assertNull($this->plugin(5, true)->$method(new \stdClass(), []));
    }

    #[DataProvider('writes')]
    public function testAllowsACallWithoutAUser(string $method): void
    {
        $this->assertNull($this->plugin(null, false)->$method(new \stdClass(), []));
    }

    private function plugin(?int $userId, bool $editable): ProtectPriceStorages
    {
        $guard = $this->createStub(FieldAclGuard::class);
        $guard->method('isEditable')->willReturn($editable);
        $user = $this->createStub(UserContextInterface::class);
        $user->method('getUserId')->willReturn($userId);

        return new ProtectPriceStorages($guard, $user);
    }
}
