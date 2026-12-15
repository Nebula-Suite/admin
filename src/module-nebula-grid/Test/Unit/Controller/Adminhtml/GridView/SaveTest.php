<?php

declare(strict_types=1);

namespace Nebula\Grid\Test\Unit\Controller\Adminhtml\GridView;

use Magento\Backend\App\Action\Context;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\Grid\Api\V1\Data\GridViewInterface;
use Nebula\Grid\Api\V1\GridViewRepositoryInterface;
use Nebula\Grid\Controller\Adminhtml\GridView\Save;
use Nebula\Grid\Model\GridViewManager;

/**
 * The manager already owns user-scoping/ownership/config validation (Task 2);
 * this controller is a thin JSON adapter around it. Coverage here is
 * deliberately narrow: params are read and forwarded correctly, the refreshed
 * list is built from the repository, and neither a domain error
 * (LocalizedException) nor an unexpected one (\Throwable) ever escapes as an
 * uncaught exception (no 500s from this endpoint).
 */
class SaveTest extends TestCase
{
    private MockObject&GridViewManager $manager;

    private MockObject&GridViewRepositoryInterface $repository;

    private MockObject&LoggerInterface $logger;

    private MockObject&RequestInterface $request;

    private MockObject&Json $json;

    private Save $controller;

    /** @var array<string, mixed>|null */
    private ?array $capturedData = null;

    protected function setUp(): void
    {
        $this->manager = $this->createMock(GridViewManager::class);
        $this->repository = $this->createMock(GridViewRepositoryInterface::class);
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->request = $this->createMock(RequestInterface::class);

        $this->json = $this->createMock(Json::class);
        $this->json->method('setData')->willReturnCallback(function (array $data): Json {
            $this->capturedData = $data;

            return $this->json;
        });

        $jsonFactory = $this->createStub(JsonFactory::class);
        $jsonFactory->method('create')->willReturn($this->json);

        $context = $this->createStub(Context::class);
        $context->method('getRequest')->willReturn($this->request);

        $this->controller = new Save($context, $this->manager, $this->repository, $jsonFactory, $this->logger);
    }

    public function testValidPostSavesAndReturnsRefreshedList(): void
    {
        $this->stubRequestParams([
            'grid_id' => 'cms_block_listing',
            'name' => 'My View',
            'config' => '{"filters":{"is_active":1}}',
        ]);

        $saved = $this->makeView(1, 'My View');

        $this->manager->expects($this->once())
            ->method('saveForCurrentUser')
            ->with('cms_block_listing', 'My View', '{"filters":{"is_active":1}}', null)
            ->willReturn($saved);

        $this->manager->method('currentUserId')->willReturn(7);

        $this->repository->expects($this->once())
            ->method('getListForUser')
            ->with(7, 'cms_block_listing')
            ->willReturn([$saved, $this->makeView(2, 'Other View')]);

        $result = $this->controller->execute();

        $this->assertSame($this->json, $result);
        $this->assertNotNull($this->capturedData);
        $this->assertTrue($this->capturedData['ok']);
        $this->assertSame(
            ['view_id' => 1, 'name' => 'My View', 'is_default' => false, 'config' => '{}'],
            $this->capturedData['view']
        );
        $this->assertIsArray($this->capturedData['views']);
        $this->assertCount(2, $this->capturedData['views']);
        $this->assertSame(1, $this->capturedData['views'][0]['view_id']);
        $this->assertSame(2, $this->capturedData['views'][1]['view_id']);
    }

    public function testUpdatePassesGivenViewIdThrough(): void
    {
        $this->stubRequestParams([
            'grid_id' => 'cms_block_listing',
            'name' => 'Renamed',
            'config' => '{}',
            'view_id' => '5',
        ]);

        $saved = $this->makeView(5, 'Renamed');

        $this->manager->expects($this->once())
            ->method('saveForCurrentUser')
            ->with('cms_block_listing', 'Renamed', '{}', 5)
            ->willReturn($saved);

        $this->manager->method('currentUserId')->willReturn(7);
        $this->repository->method('getListForUser')->willReturn([$saved]);

        $this->controller->execute();

        $this->assertTrue($this->capturedData['ok']);
    }

    public function testLocalizedExceptionFromManagerIsCaughtAsOkFalse(): void
    {
        $this->stubRequestParams([
            'grid_id' => 'cms_block_listing',
            'name' => 'My View',
            'config' => '{}',
        ]);

        $this->manager->method('saveForCurrentUser')
            ->willThrowException(new LocalizedException(__('boom')));

        $this->repository->expects($this->never())->method('getListForUser');
        $this->logger->expects($this->once())->method('warning');

        $result = $this->controller->execute();

        $this->assertSame($this->json, $result);
        $this->assertFalse($this->capturedData['ok']);
        $this->assertSame('boom', $this->capturedData['error']);
        $this->assertArrayNotHasKey('view', $this->capturedData);
    }

    public function testUnexpectedThrowableIsLoggedAndReturnsGenericErrorNotA500(): void
    {
        $this->stubRequestParams([
            'grid_id' => 'cms_block_listing',
            'name' => 'My View',
            'config' => '{}',
        ]);

        $this->manager->method('saveForCurrentUser')
            ->willThrowException(new \RuntimeException('db is on fire'));

        $this->logger->expects($this->once())->method('error');

        $result = $this->controller->execute();

        $this->assertSame($this->json, $result);
        $this->assertFalse($this->capturedData['ok']);
        $this->assertSame('Could not save the view.', $this->capturedData['error']);
    }

    /**
     * @param array<string, string> $params
     */
    private function stubRequestParams(array $params): void
    {
        $this->request->method('getParam')->willReturnCallback(
            static fn (string $key, $default = null) => $params[$key] ?? $default
        );
    }

    private function makeView(int $viewId, string $name): MockObject&GridViewInterface
    {
        $view = $this->createMock(GridViewInterface::class);
        $view->method('getViewId')->willReturn($viewId);
        $view->method('getName')->willReturn($name);
        $view->method('getIsDefault')->willReturn(false);
        $view->method('getConfig')->willReturn('{}');

        return $view;
    }
}
