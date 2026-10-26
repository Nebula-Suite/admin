<?php

declare(strict_types=1);

namespace Nebula\Form\Model\Form;

use Magento\Framework\Event\ManagerInterface as EventManager;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\ObjectManagerInterface;
use Nebula\Component\Api\V1\SaveHandlerRegistryInterface;
use Nebula\Component\Model\Event\FormSaveEvent;

/**
 * The one path a Nebula form save takes, and the first thing that ever used two mechanisms the
 * package has shipped unwired since they were written.
 *
 * `SaveHandlerRegistry` had zero bindings and no callers; `FormSaveEvent` was declared `@api`,
 * documented down to which keys its context carries, and dispatched from nowhere. A form could
 * declare `"saveHandler": "alias"` in its JSON, as the interface docblock instructs, and be silently
 * ignored — the controller went straight to `dataSource.repository` regardless. Advertised extension
 * points that do nothing are worse than absent ones: they are believed.
 *
 * Both now run here:
 *
 *   - `nebula_form_save_before` — observers may rewrite the inbound payload (strip a secret, remap a
 *     key) via {@see FormSaveEvent::setData()}, and the rewrite is what gets persisted.
 *   - the save itself — a declared `saveHandler` alias owns persistence; otherwise the repository
 *     path that was inline in the controller, unchanged.
 *   - `nebula_form_save_after` — observers see the persisted id and may add messages the response
 *     carries back.
 *
 * Extracting it from the controller is the point beyond wiring: every entity-specific save
 * controller in the theme repeats some version of the same sequence, and they can now converge on
 * this instead of each growing its own.
 */
class SavePipeline
{
    public function __construct(
        private readonly EventManager $eventManager,
        private readonly SaveHandlerRegistryInterface $saveHandlerRegistry,
        private readonly ObjectManagerInterface $objectManager
    ) {
    }

    /**
     * Persist a submitted form and return the mutation result.
     *
     * @param array<string, mixed> $definition resolved form definition
     * @param array<string, mixed> $data already validated and whitelisted payload
     * @param array<string, mixed> $context `entityId`, `storeId`, `fieldPrefix`, …
     * @return array{entityId: string|int|null, messages: list<string>, redirectUrl: string|null}
     * @throws LocalizedException when neither a save handler nor a repository is configured
     */
    public function save(string $formId, array $definition, array $data, array $context = []): array
    {
        $alias = (string) ($definition['saveHandler'] ?? '');
        $context['handlerAlias'] = $alias;

        return $this->around(
            $formId,
            $data,
            $context,
            fn (array $payload): array => $alias !== ''
                ? $this->saveViaHandler($alias, $payload, $context)
                : $this->saveViaRepository($definition, $payload, $context)
        );
    }

    /**
     * Fire both save events around a persistence step the CALLER owns.
     *
     * Nebula's entity-specific save controllers — ratings, tax rates, tax rules, agreements, custom
     * variables, grid quick-edit — each persist in a way that is genuinely theirs: a rating writes
     * its option rows, a tax rule maps class collections, quick edit touches one field. Handing that
     * to {@see save()} would mean inventing a save handler per entity for no gain. What they were
     * missing is not persistence, it is the events: `nebula_form_save_before` and `_after` were
     * dispatched from nowhere, so an observer could not see the saves that actually happen on this
     * install.
     *
     * So this is the seam for them. The callback receives the payload AFTER before-observers have
     * had it, and returns at least `entityId`; whatever it returns flows into the after event.
     *
     * @param array<string, mixed> $data
     * @param array<string, mixed> $context
     * @param callable(array<string, mixed>): array<string, mixed> $persist
     * @return array{entityId: string|int|null, messages: list<string>, redirectUrl: string|null}
     */
    public function around(string $formId, array $data, array $context, callable $persist): array
    {
        $before = new FormSaveEvent($formId, $data, $context);
        $this->eventManager->dispatch('nebula_form_save_before', ['event' => $before]);

        // Whatever the before-observers left is what gets saved. Reading it back rather than reusing
        // $data is the whole difference between an event that propagates and one that does not.
        $data = $before->getData();

        $result = $persist($data);

        $after = new FormSaveEvent(
            $formId,
            $data,
            $context,
            $result['entityId'] ?? null,
            $result['messages'] ?? []
        );
        $this->eventManager->dispatch('nebula_form_save_after', ['event' => $after]);

        return [
            'entityId' => $after->getSavedEntityId(),
            'messages' => $after->getMessages(),
            'redirectUrl' => $result['redirectUrl'] ?? null,
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    private function saveViaHandler(string $alias, array $data, array $context): array
    {
        // The registry rejects an unknown alias rather than instantiating it, so a typo in a form
        // definition is an error and not an arbitrary class construction.
        return $this->saveHandlerRegistry->get($alias)->save($data, $context);
    }

    /**
     * The default: build the entity from `dataSource` and hand it to its repository.
     *
     * Lifted from `Controller\Adminhtml\Form\Save` unchanged, including the update-vs-create branch,
     * so a form with no `saveHandler` saves exactly as it did before this class existed.
     *
     * @param array<string, mixed> $definition
     * @param array<string, mixed> $data
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     * @throws LocalizedException
     */
    private function saveViaRepository(array $definition, array $data, array $context): array
    {
        $repositoryClass = $definition['dataSource']['repository'] ?? null;
        if (!$repositoryClass) {
            throw new LocalizedException(__('No repository configured'));
        }

        $repository = $this->objectManager->get($repositoryClass);
        $entityId = $context['entityId'] ?? null;

        if ($entityId) {
            $entity = $repository->getById($entityId);
            $entity->addData($data);
        } else {
            $entity = $this->objectManager->create($definition['dataSource']['model'] ?? null);
            $entity->setData($data);
        }

        return ['entityId' => $repository->save($entity)->getId()];
    }
}
