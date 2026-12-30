<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Test\Unit\Controller;

use Magento\Backend\App\Action\Context;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Nebula\Merchandiser\Controller\Adminhtml\Merchandiser\Search;
use Nebula\Merchandiser\Model\Assignment\Reader;
use Nebula\Merchandiser\Model\Card\CardBadgePool;
use Nebula\Merchandiser\Model\Preference\UserPreferences;
use Nebula\Merchandiser\Model\Search\ProductFinder;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A picked row becomes a card without a reload, so it needs the card's badges.
 */
class SearchTest extends TestCase
{
    public function testAPickerRowCarriesTheProviderBadges(): void
    {
        $params = ['category_id' => 7, 'q' => 'tee', 'store' => 2];
        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(
            static fn (string $key, $default = null) => $params[$key] ?? $default
        );
        $context = $this->createStub(Context::class);
        $context->method('getRequest')->willReturn($request);

        $preferences = $this->createStub(UserPreferences::class);
        $preferences->method('effective')->willReturn([
            'page_size' => 24,
            'search_min_query_length' => 1,
            'search_include_assigned' => false,
            'search_include_disabled' => false,
            'search_include_invisible' => false,
        ]);
        $finder = $this->createStub(ProductFinder::class);
        $finder->method('search')->willReturn(
            ['items' => [['id' => 3], ['id' => 4]], 'total' => 2, 'page' => 1, 'pageSize' => 24]
        );
        $badge = ['label' => 'Pinned', 'tone' => 'info'];
        $pool = $this->createMock(CardBadgePool::class);
        $pool->expects($this->once())->method('forPage')->with([3, 4], 7, 2)->willReturn([4 => [$badge]]);

        $controller = new Search(
            $context,
            $this->createStub(JsonFactory::class),
            $this->createStub(LoggerInterface::class),
            $finder,
            $this->createStub(Reader::class),
            $preferences,
            $pool
        );
        $result = (new \ReflectionMethod($controller, 'handle'))->invoke($controller);

        self::assertSame([[], [$badge]], array_column($result['items'], 'badges'));
    }
}
