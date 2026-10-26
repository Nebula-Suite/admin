<?php

declare(strict_types=1);

namespace Nebula\Form\Test\Unit\Model\Form;

use Magento\Framework\Event\ManagerInterface as EventManager;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\ObjectManagerInterface;
use PHPUnit\Framework\TestCase;
use Nebula\Component\Api\V1\FormSaveHandlerInterface;
use Nebula\Component\Api\V1\SaveHandlerRegistryInterface;
use Nebula\Component\Model\Event\FormSaveEvent;
use Nebula\Form\Model\Form\SavePipeline;

/**
 * Pins two extension points that shipped `@api`, documented, and dead.
 *
 * `SaveHandlerRegistry` had zero bindings and no callers; `FormSaveEvent` was dispatched from
 * nowhere. A form could declare `"saveHandler": "alias"` exactly as the interface docblock says and
 * be silently ignored. The oracle throughout is what actually reaches the database: whether the
 * handler was called, and with which payload.
 */
class SavePipelineTest extends TestCase
{
    /** @var EventManager&\PHPUnit\Framework\MockObject\MockObject */
    private $eventManager;

    /** @var SaveHandlerRegistryInterface&\PHPUnit\Framework\MockObject\MockObject */
    private $registry;

    /** @var ObjectManagerInterface&\PHPUnit\Framework\MockObject\MockObject */
    private $objectManager;

    private SavePipeline $pipeline;

    protected function setUp(): void
    {
        $this->eventManager = $this->createMock(EventManager::class);
        $this->registry = $this->createMock(SaveHandlerRegistryInterface::class);
        $this->objectManager = $this->createMock(ObjectManagerInterface::class);
        $this->pipeline = new SavePipeline($this->eventManager, $this->registry, $this->objectManager);
    }

    /**
     * @param array<string, callable(FormSaveEvent): void> $observers
     */
    private function observe(array $observers): void
    {
        $this->eventManager->method('dispatch')
            ->willReturnCallback(static function (string $name, array $data) use ($observers): void {
                if (isset($observers[$name])) {
                    $observers[$name]($data['event']);
                }
            });
    }

    /** @return FormSaveHandlerInterface&\PHPUnit\Framework\MockObject\MockObject */
    private function handler(array $returns = ['entityId' => 7])
    {
        $handler = $this->createMock(FormSaveHandlerInterface::class);
        $handler->method('save')->willReturn($returns);

        return $handler;
    }

    public function testADeclaredAliasActuallyOwnsTheSave(): void
    {
        $this->observe([]);
        $handler = $this->handler();
        $handler->expects($this->once())
            ->method('save')
            ->with(['name' => 'x'], $this->callback(
                static fn (array $ctx): bool => ($ctx['handlerAlias'] ?? null) === 'vendor.thing'
            ));

        $this->registry->expects($this->once())->method('get')->with('vendor.thing')->willReturn($handler);
        // The repository path must not run at all when a handler owns the save.
        $this->objectManager->expects($this->never())->method('get');

        $result = $this->pipeline->save('thing_form', ['saveHandler' => 'vendor.thing'], ['name' => 'x']);

        $this->assertSame(7, $result['entityId']);
    }

    public function testABeforeObserversRewriteIsWhatGetsPersisted(): void
    {
        $this->observe([
            'nebula_form_save_before' => static function (FormSaveEvent $e): void {
                $data = $e->getData();
                unset($data['secret']);
                $data['name'] = 'rewritten';
                $e->setData($data);
            },
        ]);

        $handler = $this->handler();
        $handler->expects($this->once())->method('save')->with(['name' => 'rewritten']);
        $this->registry->method('get')->willReturn($handler);

        $this->pipeline->save(
            'thing_form',
            ['saveHandler' => 'vendor.thing'],
            ['name' => 'original', 'secret' => 'do-not-persist']
        );
    }

    public function testAnAfterObserverSeesThePersistedIdAndCanAddMessages(): void
    {
        $this->observe([
            'nebula_form_save_after' => static function (FormSaveEvent $e): void {
                $e->addMessage('Reindex scheduled for entity ' . $e->getSavedEntityId());
            },
        ]);
        $this->registry->method('get')->willReturn($this->handler(['entityId' => 42]));

        $result = $this->pipeline->save('thing_form', ['saveHandler' => 'vendor.thing'], []);

        $this->assertSame(42, $result['entityId']);
        $this->assertSame(['Reindex scheduled for entity 42'], $result['messages']);
    }

    public function testAnAfterObserverCanOverrideTheReturnedEntityId(): void
    {
        $this->observe([
            'nebula_form_save_after' => static fn (FormSaveEvent $e) => $e->setSavedEntityId('slug-42'),
        ]);
        $this->registry->method('get')->willReturn($this->handler(['entityId' => 42]));

        $result = $this->pipeline->save('thing_form', ['saveHandler' => 'vendor.thing'], []);

        $this->assertSame('slug-42', $result['entityId']);
    }

    public function testWithNoAliasTheRepositoryPathIsUnchanged(): void
    {
        $this->observe([]);
        $this->registry->expects($this->never())->method('get');

        $entity = new \Magento\Framework\DataObject();
        $repository = new class ($entity) {
            public function __construct(private readonly \Magento\Framework\DataObject $entity)
            {
            }

            public function save(\Magento\Framework\DataObject $entity): \Magento\Framework\DataObject
            {
                $entity->setId(11);
                return $entity;
            }
        };

        $this->objectManager->method('get')->willReturn($repository);
        $this->objectManager->method('create')->willReturn($entity);

        $result = $this->pipeline->save(
            'thing_form',
            ['dataSource' => ['repository' => 'Repo', 'model' => 'Model']],
            ['name' => 'x']
        );

        $this->assertSame(11, $result['entityId']);
        $this->assertSame('x', $entity->getName(), 'The payload must reach the entity.');
    }

    public function testAFormWithNeitherHandlerNorRepositoryIsAnError(): void
    {
        $this->observe([]);

        $this->expectException(LocalizedException::class);
        $this->pipeline->save('thing_form', [], []);
    }

    public function testBothEventsFireAndInOrder(): void
    {
        $seen = [];
        $this->eventManager->method('dispatch')
            ->willReturnCallback(static function (string $name) use (&$seen): void {
                $seen[] = $name;
            });
        $this->registry->method('get')->willReturn($this->handler());

        $this->pipeline->save('thing_form', ['saveHandler' => 'vendor.thing'], []);

        $this->assertSame(['nebula_form_save_before', 'nebula_form_save_after'], $seen);
    }
}
