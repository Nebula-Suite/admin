<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Test\Unit\Controller;

use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\Merchandiser\Controller\Adminhtml\Merchandiser\Page;
use Nebula\Merchandiser\Model\Assignment\Reader;
use Nebula\Merchandiser\Model\Config;
use Nebula\Merchandiser\Model\Preference\UserPreferences;

/**
 * The page size reaches the reader as a clamped number, so a forged query string
 * cannot ask the collection for a whole category in one load.
 */
class PageTest extends TestCase
{
    /**
     * @param array<string, mixed> $params
     * @param int $expectedPageSize the size the reader must be asked for
     * @return array<string, mixed>
     */
    private function page(array $params, int $expectedPageSize): array
    {
        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(
            static fn (string $key, $default = null) => $params[$key] ?? $default
        );
        $context = $this->createStub(Context::class);
        $context->method('getRequest')->willReturn($request);

        $preferences = $this->createStub(UserPreferences::class);
        $preferences->method('effective')->willReturn(['page_size' => 24]);

        $reader = $this->createMock(Reader::class);
        $reader->expects($this->once())->method('page')
            ->with(7, 1, $expectedPageSize, 0, '')
            ->willReturn(['items' => [], 'total' => 0, 'page' => 1, 'pageSize' => $expectedPageSize]);

        $controller = new Page(
            $context,
            $this->createStub(JsonFactory::class),
            $this->createStub(LoggerInterface::class),
            $reader,
            $preferences,
            new Config($this->createStub(ScopeConfigInterface::class))
        );
        $handle = new \ReflectionMethod($controller, 'handle');

        return $handle->invoke($controller);
    }

    public function testCapsARequestedPageSize(): void
    {
        $this->page(['category_id' => 7, 'page_size' => 100000], 100);
    }

    public function testAllowsTheLargestOfferedPageSize(): void
    {
        $this->page(['category_id' => 7, 'page_size' => 100], 100);
    }

    public function testPassesASmallerRequestedPageSizeThrough(): void
    {
        $this->page(['category_id' => 7, 'page_size' => 12], 12);
    }

    public function testFallsBackToThePreferredPageSize(): void
    {
        $this->page(['category_id' => 7], 24);
    }
}
