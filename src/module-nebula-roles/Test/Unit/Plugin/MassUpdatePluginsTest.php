<?php

declare(strict_types=1);

namespace Nebula\Roles\Test\Unit\Plugin;

use Magento\Backend\Model\View\Result\Redirect;
use Magento\Backend\Model\View\Result\RedirectFactory;
use Magento\Catalog\Controller\Adminhtml\Product\Action\Attribute\Save;
use Magento\Catalog\Model\Product\Action;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\AuthorizationException;
use Magento\Framework\Message\ManagerInterface;
use Nebula\Form\Model\Field\FieldAclGuard;
use Nebula\Roles\Model\ActingUser;
use Nebula\Roles\Model\MassUpdateCheck;
use Nebula\Roles\Plugin\ProtectMassUpdate;
use Nebula\Roles\Plugin\RefuseMassUpdateForm;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MassUpdatePluginsTest extends TestCase
{
    /**
     * @return array<string, array{0: int|null, 1: bool, 2: array<string, mixed>, 3: bool}>
     */
    public static function updates(): array
    {
        return [
            'price' => [5, false, ['name' => 'x', 'price' => 1], false],
            'bundle price type' => [5, false, ['price_type' => 0], false],
            'no price' => [5, false, ['name' => 'x'], true],
            'with the right' => [5, true, ['price' => 1, 'price_type' => 0], true],
            'script or cron' => [null, false, ['price' => 1], true],
        ];
    }

    /**
     * @param array<string, mixed> $attributes
     */
    #[DataProvider('updates')]
    public function testTheWriteIsRefused(?int $userId, bool $mayEdit, array $attributes, bool $allowed): void
    {
        if (!$allowed) {
            $this->expectException(AuthorizationException::class);
        }

        self::assertNull((new ProtectMassUpdate($this->check($userId, $mayEdit)))->beforeUpdateAttributes(
            $this->createStub(Action::class),
            [1],
            $attributes,
            0
        ));
    }

    /**
     * @param array<string, mixed> $attributes
     */
    #[DataProvider('updates')]
    public function testTheFormIsRefusedBeforeItQueues(
        ?int $userId,
        bool $mayEdit,
        array $attributes,
        bool $allowed
    ): void {
        $request = $this->createStub(Http::class);
        $request->method('getParam')->willReturn($attributes);
        $action = $this->createStub(Save::class);
        $action->method('getRequest')->willReturn($request);
        $redirect = $this->createStub(Redirect::class);
        $redirect->method('setPath')->willReturnSelf();
        $redirects = $this->createStub(RedirectFactory::class);
        $redirects->method('create')->willReturn($redirect);

        $result = (new RefuseMassUpdateForm(
            $this->check($userId, $mayEdit),
            $this->createStub(ManagerInterface::class),
            $redirects
        ))->aroundExecute($action, static fn (): string => 'queued');

        self::assertSame($allowed ? 'queued' : $redirect, $result);
    }

    private function check(?int $userId, bool $mayEdit): MassUpdateCheck
    {
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn($mayEdit);
        $user = $this->createStub(ActingUser::class);
        $user->method('getUserId')->willReturn($userId);

        return new MassUpdateCheck(
            new FieldAclGuard($authorization, ['Nebula_Roles::product_price' => ['price']]),
            $user
        );
    }
}
