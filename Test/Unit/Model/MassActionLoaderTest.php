<?php

declare(strict_types=1);

namespace Nebula\Grid\Test\Unit\Model;

use Magento\Framework\App\State;
use PHPUnit\Framework\TestCase;
use Nebula\Component\Model\OptionSourceResolver;
use Nebula\Grid\Model\MassActionLoader;

/**
 * Pins F2: MassActionLoader resolves each additional-field `optionsSource`
 * alias into a concrete `options` (value => label) map, leaves inline options
 * untouched, and tolerates disabled / additional-less actions.
 */
class MassActionLoaderTest extends TestCase
{
    public function testOptionsSourceIsResolvedWhenOptionsEmpty(): void
    {
        $resolver = $this->createMock(OptionSourceResolver::class);
        $resolver->expects($this->once())
            ->method('toLabelMap')
            ->with('review.status')
            ->willReturn(['1' => 'Pending', '2' => 'Approved', '3' => 'Not Approved']);

        $loader = new MassActionLoader($resolver, $this->stateStub());
        $actions = $loader->load([
            'settings' => [
                'massActions' => [
                    [
                        'id' => 'update_status',
                        'label' => 'Update Status',
                        'url' => 'review/status',
                        'field' => 'reviews',
                        'additional' => [
                            ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'optionsSource' => 'review.status'],
                        ],
                    ],
                ],
            ],
        ]);

        $this->assertSame(
            ['1' => 'Pending', '2' => 'Approved', '3' => 'Not Approved'],
            $actions[0]['additional'][0]['options']
        );
    }

    public function testInlineOptionsAreLeftUntouched(): void
    {
        $resolver = $this->createMock(OptionSourceResolver::class);
        $resolver->expects($this->never())->method('toLabelMap');

        $loader = new MassActionLoader($resolver, $this->stateStub());
        $actions = $loader->load([
            'settings' => [
                'massActions' => [
                    [
                        'id' => 'update_status',
                        'label' => 'Update Status',
                        'url' => 'review/status',
                        'additional' => [
                            ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'options' => ['a' => 'A']],
                        ],
                    ],
                ],
            ],
        ]);

        $this->assertSame(['a' => 'A'], $actions[0]['additional'][0]['options']);
    }

    public function testResolvesEachFieldAcrossMultipleActions(): void
    {
        $resolver = $this->createStub(OptionSourceResolver::class);
        $resolver->method('toLabelMap')->willReturnMap([
            ['review.status', ['1' => 'Pending']],
            ['store.list', ['0' => 'All Store Views']],
        ]);

        $loader = new MassActionLoader($resolver, $this->stateStub());
        $actions = $loader->load([
            'settings' => [
                'massActions' => [
                    [
                        'id' => 'a',
                        'label' => 'A',
                        'url' => 'x/a',
                        'additional' => [['name' => 'status', 'label' => 'S', 'type' => 'select', 'optionsSource' => 'review.status']],
                    ],
                    [
                        'id' => 'b',
                        'label' => 'B',
                        'url' => 'x/b',
                        'additional' => [['name' => 'store', 'label' => 'Store', 'type' => 'select', 'optionsSource' => 'store.list']],
                    ],
                ],
            ],
        ]);

        $this->assertSame(['1' => 'Pending'], $actions[0]['additional'][0]['options']);
        $this->assertSame(['0' => 'All Store Views'], $actions[1]['additional'][0]['options']);
    }

    public function testActionWithoutAdditionalIsPassedThroughUnchanged(): void
    {
        $resolver = $this->createMock(OptionSourceResolver::class);
        $resolver->expects($this->never())->method('toLabelMap');

        $loader = new MassActionLoader($resolver, $this->stateStub());
        $action = ['id' => 'delete', 'label' => 'Delete', 'url' => 'x/delete', 'field' => 'ids'];
        $actions = $loader->load(['settings' => ['massActions' => [$action]]]);

        $this->assertSame($action, $actions[0]);
    }

    public function testDisabledMassActionsYieldsEmptyList(): void
    {
        $loader = new MassActionLoader($this->createStub(OptionSourceResolver::class), $this->stateStub());

        // Schema allows massActions:false to disable them.
        $this->assertSame([], $loader->load(['settings' => ['massActions' => false]]));
    }

    public function testMissingMassActionsYieldsEmptyList(): void
    {
        $loader = new MassActionLoader($this->createStub(OptionSourceResolver::class), $this->stateStub());

        $this->assertSame([], $loader->load([]));
        $this->assertSame([], $loader->load(['settings' => []]));
    }

    public function testDeveloperOnlyActionIsKeptInDeveloperMode(): void
    {
        $loader = new MassActionLoader(
            $this->createStub(OptionSourceResolver::class),
            $this->stateStub(State::MODE_DEVELOPER)
        );

        $actions = $loader->load([
            'settings' => [
                'massActions' => [
                    ['id' => 'enable', 'label' => 'Enable', 'url' => 'cache/enable', 'developerOnly' => true],
                    ['id' => 'refresh', 'label' => 'Refresh', 'url' => 'cache/refresh'],
                ],
            ],
        ]);

        $this->assertSame(['enable', 'refresh'], array_column($actions, 'id'));
    }

    public function testDeveloperOnlyActionsAreHiddenOutsideDeveloperMode(): void
    {
        foreach ([State::MODE_PRODUCTION, State::MODE_DEFAULT] as $mode) {
            $loader = new MassActionLoader(
                $this->createStub(OptionSourceResolver::class),
                $this->stateStub($mode)
            );

            $actions = $loader->load([
                'settings' => [
                    'massActions' => [
                        ['id' => 'enable', 'label' => 'Enable', 'url' => 'cache/enable', 'developerOnly' => true],
                        ['id' => 'disable', 'label' => 'Disable', 'url' => 'cache/disable', 'developerOnly' => true],
                        ['id' => 'refresh', 'label' => 'Refresh', 'url' => 'cache/refresh'],
                    ],
                ],
            ]);

            $this->assertSame(['refresh'], array_column($actions, 'id'), "mode: {$mode}");
            $this->assertSame([0], array_keys($actions), 'the surviving list must be reindexed from 0');
        }
    }

    private function stateStub(string $mode = State::MODE_DEVELOPER): State
    {
        $state = $this->createMock(State::class);
        $state->method('getMode')->willReturn($mode);

        return $state;
    }
}
