<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Controller\Adminhtml\CustomerCart;

use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\DataObject;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Item;
use Nebula\Theme\Controller\Adminhtml\CustomerCart\Update;
use Nebula\Theme\Model\Customer\CartSummary;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The Configure dialog posts a buy request for one line of a customer's cart. The post also carries the
 * routing fields and whatever else a crafted request adds; only core's add-to-cart fields may reach the line.
 */
class UpdateTest extends TestCase
{
    private Quote&MockObject $quote;
    private CartRepositoryInterface&MockObject $quoteRepository;

    /** @var array<string, mixed> */
    private array $data = [];

    /** @var array<string, mixed> */
    private array $post = [];

    public function testOnlyBuyRequestFieldsReachTheLine(): void
    {
        $this->arrange();
        $this->post = [
            'form_key' => 'k',
            'customer_id' => '3',
            'item_id' => '33',
            'super_attribute' => ['145' => '167'],
            'qty' => '2',
            'custom_price' => '0.01',
            'product' => '99',
        ];

        $posted = null;
        $this->quote->expects($this->once())->method('updateItem')
            ->with(33, $this->callback(static function (DataObject $request) use (&$posted): bool {
                $posted = $request->getData();

                return true;
            }));
        $this->quoteRepository->expects($this->once())->method('save')->with($this->quote);

        $this->controller()->execute();

        self::assertSame(['super_attribute' => ['145' => '167'], 'qty' => '2'], $posted);
        self::assertTrue($this->data['ok']);
    }

    public function testALineWithoutAPostedQtyKeepsItsOwn(): void
    {
        $this->arrange();
        $this->post = ['customer_id' => '3', 'item_id' => '33', 'links' => ['7']];

        $this->quote->expects($this->once())->method('updateItem')
            ->with(33, $this->callback(static fn (DataObject $request): bool => $request->getData() === ['links' => ['7'], 'qty' => 4.0]));
        $this->quoteRepository->expects($this->once())->method('save');

        $this->controller()->execute();
    }

    /**
     * The dialog cannot upload, so a stored upload is kept by asking core to `save_old` it; without that core drops
     * the file, or refuses the line when the option is required. `save_new` would expect an upload in this request.
     */
    public function testAStoredUploadIsKeptAndNothingElseRidesOnTheFileAction(): void
    {
        $this->arrange();
        $this->post = [
            'customer_id' => '3',
            'item_id' => '33',
            'options' => ['5' => '2'],
            'options_1_file_action' => 'save_old',
            'options_4_file_action' => 'save_new',
            'options_x_file_action' => 'save_old',
        ];

        $this->quote->expects($this->once())->method('updateItem')
            ->with(33, $this->callback(static fn (DataObject $request): bool => $request->getData() === [
                'options' => ['5' => '2'],
                'qty' => 4.0,
                'options_1_file_action' => 'save_old',
            ]));
        $this->quoteRepository->expects($this->once())->method('save');

        $this->controller()->execute();
    }

    public function testALineThatIsGoneIsRefusedWithoutTouchingTheCart(): void
    {
        $this->arrange();
        $this->post = ['customer_id' => '3', 'item_id' => '404', 'super_attribute' => ['145' => '167']];

        $this->quote->expects($this->never())->method('updateItem');
        $this->quoteRepository->expects($this->never())->method('save');

        $this->controller()->execute();

        self::assertFalse($this->data['ok']);
    }

    public function testTheActionAsksForTheRightToManageCustomers(): void
    {
        self::assertSame('Magento_Customer::manage', Update::ADMIN_RESOURCE);
    }

    private function arrange(): void
    {
        $item = $this->createStub(Item::class);
        $item->method('getQty')->willReturn(4.0);

        $this->quote = $this->createMock(Quote::class);
        $this->quote->method('getItemById')->willReturnCallback(static fn ($id) => (int) $id === 33 ? $item : false);
        $this->quoteRepository = $this->createMock(CartRepositoryInterface::class);
    }

    private function controller(): Update
    {
        $request = $this->createStub(HttpRequest::class);
        $request->method('getParam')->willReturnCallback(fn (string $key) => $this->post[$key] ?? null);
        $request->method('getPostValue')->willReturnCallback(fn () => $this->post);

        $context = $this->createStub(Context::class);
        $context->method('getRequest')->willReturn($request);

        $json = $this->createStub(Json::class);
        $json->method('setData')->willReturnCallback(function (array $data) use (&$json) {
            $this->data = $data;

            return $json;
        });
        $jsonFactory = $this->createStub(JsonFactory::class);
        $jsonFactory->method('create')->willReturn($json);

        $cartSummary = $this->createStub(CartSummary::class);
        $cartSummary->method('activeQuote')->willReturn($this->quote);
        $cartSummary->method('forQuote')->willReturn(['items' => []]);

        return new Update($context, $jsonFactory, $cartSummary, $this->quoteRepository);
    }
}
