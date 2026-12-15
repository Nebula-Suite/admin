<?php

declare(strict_types=1);

namespace Nebula\Component\Plugin\Definition;

use Nebula\Component\Api\V1\DefinitionResolverInterface;
use Nebula\Component\Model\Event\DefinitionResolveEvent;

/**
 * Fires typed lifecycle events around every definition resolution.
 *
 * Events:
 *   - `nebula_definition_resolved_before` — observers can **short-circuit**: an observer that
 *     calls {@see DefinitionResolveEvent::setDefinition()} with a non-empty definition supplies
 *     the answer, and resolution is skipped entirely. That is the preload/cache hook.
 *   - `nebula_definition_resolved_after` — observers can enrich the merged definition before it
 *     reaches grids and forms; receives the same event populated with the resolved payload.
 *
 * Observers that mutate the event's definition via `setDefinition()` see their changes propagate
 * to the caller, for both events.
 *
 * This is `around` and not `before` + `after` for a structural reason: a `before` plugin may only
 * rewrite the arguments it was given. It cannot hand back a definition, so the earlier
 * `beforeResolve()` built an event, dispatched it, and then dropped `$event->getDefinition()` on
 * the floor while this docblock promised the opposite. An observer could set a definition, watch
 * nothing happen, and have no error to explain it. The advertised contract was never achievable
 * in that shape; it is here.
 */
class LifecycleEventDispatcher
{
    public function __construct(
        private readonly \Magento\Framework\Event\ManagerInterface $eventManager
    ) {
    }

    /**
     * @param callable(string, string): array<string, mixed> $proceed
     * @return array<string, mixed>
     */
    public function aroundResolve(
        DefinitionResolverInterface $subject,
        callable $proceed,
        string $type,
        string $id
    ): array {
        $before = new DefinitionResolveEvent($type, $id, []);
        $this->eventManager->dispatch('nebula_definition_resolved_before', ['event' => $before]);

        // A non-empty definition from a `before` observer IS the answer: skip resolution. Empty
        // means "no opinion", not "resolve to nothing", because that is the state the event starts
        // in and an observer that never touches it must not blank the definition.
        $supplied = $before->getDefinition();
        $result = $supplied !== [] ? $supplied : $proceed($type, $id);

        $after = new DefinitionResolveEvent($type, $id, $result);
        $this->eventManager->dispatch('nebula_definition_resolved_after', ['event' => $after]);

        return $after->getDefinition();
    }
}
