<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Test\Unit\Model\Import;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Event\ManagerInterface as EventManager;
use Magento\Framework\Filter\TranslitUrl;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\ImportExport\Model\Import;
use Magento\ImportExport\Model\ResourceModel\Import\Data;
use Nebula\Component\Api\V1\SaveHandlerRegistryInterface;
use Nebula\Component\Model\Event\FormSaveEvent;
use Nebula\Form\Model\Form\SavePipeline;
use Nebula\LandingPage\Api\V1\Csv\ColumnProviderInterface;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;
use Nebula\LandingPage\Api\V1\LandingPageRepositoryInterface;
use Nebula\LandingPage\Model\CampaignTime;
use Nebula\LandingPage\Model\Csv\PageRow;
use Nebula\LandingPage\Model\Csv\StoreCodes;
use Nebula\LandingPage\Model\Import\LandingPage as ImportEntity;
use Nebula\LandingPage\Model\LandingPage;
use Nebula\LandingPage\Model\LandingPageFactory;
use Nebula\LandingPage\Model\ResourceModel\LandingPage\Collection;
use Nebula\LandingPage\Model\ResourceModel\LandingPage\CollectionFactory;
use Nebula\LandingPage\Model\SavePayload;
use Nebula\LandingPage\Model\UrlKey;
use PHPUnit\Framework\TestCase;

class LandingPageTest extends TestCase
{
    /**
     * A provider column reaches the after event together with the saved page id, which is what a
     * Pro observer needs to persist it. SavePayload drops the key, so this path is the only one.
     */
    public function testProviderColumnReachesTheAfterEventWithTheSavedPageId(): void
    {
        $provider = new class implements ColumnProviderInterface {
            public function columns(): array
            {
                return ['pro_sort'];
            }

            public function errors(array $row, array $storeIdByCode, bool $isNew): array
            {
                return [];
            }

            public function toPost(array $row, array $storeIdByCode, ?LandingPageInterface $existing): array
            {
                return ['pro_sort' => (int) $row['pro_sort']];
            }

            public function fromPage(LandingPageInterface $page): array
            {
                return [];
            }
        };

        $timezone = $this->createMock(TimezoneInterface::class);
        $timezone->method('getConfigTimezone')->willReturn('Europe/Amsterdam');
        $pageRow = new PageRow(
            new UrlKey(new TranslitUrl($this->createMock(ScopeConfigInterface::class))),
            new CampaignTime($timezone),
            ['pro' => $provider]
        );

        $persisted = [];
        $events = $this->createMock(EventManager::class);
        $events->method('dispatch')->willReturnCallback(
            function (string $name, array $payload) use (&$persisted): void {
                /** @var FormSaveEvent $event */
                $event = $payload['event'];
                if ($name === 'nebula_form_save_after') {
                    $persisted[(int) $event->getSavedEntityId()] = $event->getData()['pro_sort'] ?? null;
                }
            }
        );
        $pipeline = new SavePipeline(
            $events,
            $this->createMock(SaveHandlerRegistryInterface::class),
            $this->createMock(ObjectManagerInterface::class)
        );

        $page = $this->createMock(LandingPage::class);
        $page->method('getPageId')->willReturn(7);
        $pageFactory = $this->createMock(LandingPageFactory::class);
        $pageFactory->method('create')->willReturn($page);
        $repository = $this->createMock(LandingPageRepositoryInterface::class);
        $repository->expects(self::once())->method('save')->with($page);

        $collection = $this->createMock(Collection::class);
        $collection->method('getAllIds')->willReturn([]);
        $collectionFactory = $this->createMock(CollectionFactory::class);
        $collectionFactory->method('create')->willReturn($collection);
        $storeCodes = $this->createMock(StoreCodes::class);
        $storeCodes->method('idByCode')->willReturn(['default' => 1]);

        $source = $this->createMock(Data::class);
        $source->method('getNextUniqueBunch')->willReturnOnConsecutiveCalls(
            [2 => ['url_key' => 'sale', 'title' => 'Sale', 'store_codes' => 'default', 'pro_sort' => '5']],
            false
        );

        $import = $this->getMockBuilder(ImportEntity::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['validateRow', 'getBehavior', 'getIds', 'updateItemsCounterStats'])
            ->getMock();
        $import->method('validateRow')->willReturn(true);
        $import->method('getBehavior')->willReturn(Import::BEHAVIOR_ADD_UPDATE);
        $import->method('getIds')->willReturn([]);

        $inject = static function (object $target, array $values): void {
            foreach ($values as $name => $value) {
                $property = new \ReflectionProperty($target instanceof ImportEntity ? ImportEntity::class : $target::class, $name);
                $property->setValue($target, $value);
            }
        };
        $inject($import, [
            'pageRow' => $pageRow,
            'storeCodes' => $storeCodes,
            'payload' => $this->createMock(SavePayload::class),
            'repository' => $repository,
            'pageFactory' => $pageFactory,
            'collectionFactory' => $collectionFactory,
            'savePipeline' => $pipeline,
            'pendingHubs' => [],
            'seenKeys' => [],
        ]);
        (new \ReflectionProperty(\Magento\ImportExport\Model\Import\AbstractEntity::class, '_dataSourceModel'))
            ->setValue($import, $source);

        $method = new \ReflectionMethod(ImportEntity::class, '_importData');
        $method->invoke($import);

        self::assertSame([7 => 5], $persisted);
    }
}
