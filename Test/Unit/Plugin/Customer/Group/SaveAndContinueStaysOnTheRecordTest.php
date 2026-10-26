<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Plugin\Customer\Group;

use Magento\Customer\Api\Data\GroupInterface;
use Magento\Customer\Api\GroupRepositoryInterface;
use Magento\Customer\Controller\Adminhtml\Group\Save;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Forward;
use Magento\Framework\Controller\Result\Redirect;
use PHPUnit\Framework\TestCase;
use Nebula\Theme\Model\Customer\Group\LastSavedGroup;
use Nebula\Theme\Plugin\Customer\Group\RecordLastSavedGroup;
use Nebula\Theme\Plugin\Customer\Group\SaveAndContinueStaysOnTheRecord;

/**
 * The redirect rewrite, and the four cases where it must keep its hands off.
 *
 * The dangerous direction here is firing when it should not: this plugin changes where an admin
 * lands after a save, so a wrong "yes" sends someone to an edit page for a record that was never
 * written, holding a success message that is not true. Every test below except the first is a
 * case that must come back unchanged, which is why there are more of those than of the happy path.
 */
final class SaveAndContinueStaysOnTheRecordTest extends TestCase
{
    private function plugin(string $back, ?int $savedId): SaveAndContinueStaysOnTheRecord
    {
        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(
            static fn (string $key, $default = null) => $key === 'back' ? $back : $default
        );

        $holder = new LastSavedGroup();
        if ($savedId !== null) {
            $holder->remember($savedId);
        }

        return new SaveAndContinueStaysOnTheRecord($request, $holder);
    }

    public function testItSendsANonEmptyBackToTheRecordThatWasSaved(): void
    {
        $redirect = $this->createMock(Redirect::class);
        $redirect->expects($this->once())
            ->method('setPath')
            ->with('customer/group/edit', ['id' => 7]);

        $this->plugin('continue', 7)->afterExecute($this->createStub(Save::class), $redirect);
    }

    /**
     * Core writes `edit`, Nebula's form-shell writes `continue`, CMS writes `close`/`duplicate`.
     * Nothing here compares the value, because comparing it to the wrong literal is a plugin that
     * silently never fires — which is exactly what this project's own plan document would have
     * produced, having recorded the value as `edit`.
     */
    public function testItDoesNotCareWhichNonEmptyBackValueWasPosted(): void
    {
        foreach (['edit', 'continue', '1', 'duplicate'] as $value) {
            $redirect = $this->createMock(Redirect::class);
            $redirect->expects($this->once())
                ->method('setPath')
                ->with('customer/group/edit', ['id' => 3]);

            $this->plugin($value, 3)->afterExecute($this->createStub(Save::class), $redirect);
        }
    }

    public function testAPlainSaveIsLeftAlone(): void
    {
        $redirect = $this->createMock(Redirect::class);
        $redirect->expects($this->never())->method('setPath');

        $this->plugin('', 7)->afterExecute($this->createStub(Save::class), $redirect);
    }

    /**
     * An empty holder means the repository never returned, which means the save failed — and core
     * has already redirected to the edit page with the error on it. Rewriting that would be
     * claiming a record exists when it does not.
     */
    public function testAFailedSaveIsLeftAlone(): void
    {
        $redirect = $this->createMock(Redirect::class);
        $redirect->expects($this->never())->method('setPath');

        $this->plugin('continue', null)->afterExecute($this->createStub(Save::class), $redirect);
    }

    /** Core forwards to `new` when no tax class was posted. A forward is not a redirect. */
    public function testAForwardIsLeftAlone(): void
    {
        $forward = $this->createStub(Forward::class);

        $result = $this->plugin('continue', 7)->afterExecute($this->createStub(Save::class), $forward);

        $this->assertSame($forward, $result);
    }

    public function testTheRepositoryPluginNotesTheIdAndReturnsTheGroupUntouched(): void
    {
        $holder = new LastSavedGroup();
        $group = $this->createStub(GroupInterface::class);
        $group->method('getId')->willReturn(11);

        $returned = (new RecordLastSavedGroup($holder))
            ->afterSave($this->createStub(GroupRepositoryInterface::class), $group);

        $this->assertSame($group, $returned);
        $this->assertSame(11, $holder->getId());
    }
}
