<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit\Plugin\Definition;

use Magento\Framework\Event\ManagerInterface;
use PHPUnit\Framework\TestCase;
use Nebula\Component\Api\V1\DefinitionResolverInterface;
use Nebula\Component\Model\Event\DefinitionResolveEvent;
use Nebula\Component\Plugin\Definition\LifecycleEventDispatcher;

/**
 * Pins the lifecycle contract that the docblock always advertised and the code did not keep.
 *
 * The old `beforeResolve()` dispatched the `_before` event and then discarded the definition an
 * observer had set, because a `before` plugin can only rewrite arguments. An observer could
 * short-circuit, see it silently ignored, and get no error to explain it. The oracle here is what
 * the caller actually receives, and whether `$proceed` ran at all.
 */
class LifecycleEventDispatcherTest extends TestCase
{
    /** @var ManagerInterface&\PHPUnit\Framework\MockObject\MockObject */
    private $eventManager;

    private LifecycleEventDispatcher $dispatcher;

    /** @var DefinitionResolverInterface&\PHPUnit\Framework\MockObject\MockObject */
    private $subject;

    protected function setUp(): void
    {
        $this->eventManager = $this->createMock(ManagerInterface::class);
        $this->subject = $this->createMock(DefinitionResolverInterface::class);
        $this->dispatcher = new LifecycleEventDispatcher($this->eventManager);
    }

    /**
     * Let each dispatched event be inspected and mutated, the way an observer would.
     *
     * @param array<string, callable(DefinitionResolveEvent): void> $observers keyed by event name
     */
    private function observe(array $observers): void
    {
        $this->eventManager->method('dispatch')
            ->willReturnCallback(function (string $name, array $data) use ($observers): void {
                if (isset($observers[$name])) {
                    $observers[$name]($data['event']);
                }
            });
    }

    public function testBeforeObserverCanShortCircuitResolutionEntirely(): void
    {
        $this->observe([
            'nebula_definition_resolved_before' => static function (DefinitionResolveEvent $e): void {
                $e->setDefinition(['from' => 'cache']);
            },
        ]);

        $proceedRan = false;
        $result = $this->dispatcher->aroundResolve(
            $this->subject,
            function () use (&$proceedRan): array {
                $proceedRan = true;
                return ['from' => 'disk'];
            },
            'form',
            'cms_page_edit'
        );

        $this->assertSame(['from' => 'cache'], $result, 'The before observer’s definition must reach the caller.');
        $this->assertFalse($proceedRan, 'Supplying a definition must skip resolution, not merely precede it.');
    }

    public function testAnObserverThatSetsNothingDoesNotBlankTheDefinition(): void
    {
        // The event starts empty, so "empty" cannot mean "resolve to nothing" — that would make
        // every no-opinion observer destructive.
        $this->observe([]);

        $result = $this->dispatcher->aroundResolve(
            $this->subject,
            static fn (): array => ['from' => 'disk'],
            'form',
            'cms_page_edit'
        );

        $this->assertSame(['from' => 'disk'], $result);
    }

    public function testAfterObserverCanEnrichTheResolvedDefinition(): void
    {
        $this->observe([
            'nebula_definition_resolved_after' => static function (DefinitionResolveEvent $e): void {
                $definition = $e->getDefinition();
                $definition['extra'] = true;
                $e->setDefinition($definition);
            },
        ]);

        $result = $this->dispatcher->aroundResolve(
            $this->subject,
            static fn (): array => ['from' => 'disk'],
            'form',
            'cms_page_edit'
        );

        $this->assertSame(['from' => 'disk', 'extra' => true], $result);
    }

    public function testBothEventsFireAndCarryTheTypeAndId(): void
    {
        $seen = [];
        $this->eventManager->method('dispatch')
            ->willReturnCallback(function (string $name, array $data) use (&$seen): void {
                $seen[$name] = [$data['event']->getType(), $data['event']->getId()];
            });

        $this->dispatcher->aroundResolve(
            $this->subject,
            static fn (): array => [],
            'grid',
            'customer_listing'
        );

        $this->assertSame(
            [
                'nebula_definition_resolved_before' => ['grid', 'customer_listing'],
                'nebula_definition_resolved_after' => ['grid', 'customer_listing'],
            ],
            $seen
        );
    }

    public function testShortCircuitStillFiresTheAfterEventSoEnrichersAreNotSkipped(): void
    {
        $afterFired = false;
        $this->observe([
            'nebula_definition_resolved_before' => static fn (DefinitionResolveEvent $e) => $e->setDefinition(['a' => 1]),
            'nebula_definition_resolved_after' => static function (DefinitionResolveEvent $e) use (&$afterFired): void {
                $afterFired = true;
            },
        ]);

        $this->dispatcher->aroundResolve($this->subject, static fn (): array => [], 'form', 'x');

        $this->assertTrue($afterFired);
    }
}
