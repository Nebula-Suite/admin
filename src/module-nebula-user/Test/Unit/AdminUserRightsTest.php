<?php

declare(strict_types=1);

namespace Nebula\User\Test\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The users list and the user form ask for the right of core's user controllers.
 */
class AdminUserRightsTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function definitions(): array
    {
        return ['list' => ['grid/admin_user_listing'], 'form' => ['form/admin_user_edit']];
    }

    #[DataProvider('definitions')]
    public function testItAsksForTheUsersRight(string $path): void
    {
        $file = dirname(__DIR__, 2) . '/view/adminhtml/' . $path . '.json';
        $definition = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame('Magento_User::acl_users', $definition['acl']);
    }
}
