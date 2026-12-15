<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Controller\Adminhtml\OrderCreate;

use Magento\Backend\App\Action\Context;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Message\ManagerInterface;
use Magento\Quote\Model\Quote;
use Magento\Sales\Model\AdminOrder\Create as OrderCreate;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Nebula\Theme\Controller\Adminhtml\OrderCreate\AddProducts;
use Nebula\Theme\Model\OrderCreate\PostedQuoteData;

/**
 * What this reader does with an absent `item` key (#246).
 *
 * The selection picker in the `links` format emits its inputs only inside the `x-for`, so a picker
 * with nothing staged posts no field at all and this controller is called with the key missing. That
 * is indistinguishable from "the picker was not on the page", so the meaning has to be decided here
 * rather than inferred: **absent means nothing to add**, never "empty the thing you already have".
 *
 * Pinning it is the point. This controller adds to a quote, so the reading that would be dangerous
 * is the one no test forbids today.
 */
class AddProductsTest extends TestCase
{
    private HttpRequest $request;
    private OrderCreate&MockObject $orderCreate;
    private ManagerInterface&MockObject $messageManager;
    private AddProducts $controller;

    /** @var array<string, mixed> */
    private array $post = [];

    /** @var array<int, string> */
    private array $names = [];

    public function testAnAbsentItemKeyAddsNothingAndWarns(): void
    {
        $this->post = [];

        $this->orderCreate->expects($this->never())->method('addProduct');
        $this->orderCreate->expects($this->never())->method('saveQuote');
        $this->messageManager->expects($this->once())->method('addWarningMessage');

        $this->controller->execute();
    }

    /**
     * #245's fix for the `flat` format posts a blank entry so the field is always present. If the
     * `links` format ever gains an equivalent, the blank row arrives here, and a row with no id is
     * the same statement as no row at all.
     */
    public function testRowsThatCarryNoIdAreTheSameAsNoRows(): void
    {
        $this->post = ['item' => [['id' => '', 'position' => 0], ['id' => '0', 'qty' => 2]]];

        $this->orderCreate->expects($this->never())->method('addProduct');
        $this->messageManager->expects($this->once())->method('addWarningMessage');

        $this->controller->execute();
    }

    /**
     * The control. Without it, both tests above would pass on a controller that does nothing at all,
     * and "adds nothing when the key is absent" would be a claim about a broken action.
     */
    public function testARealRowIsStillAddedToTheQuote(): void
    {
        $this->post = ['item' => [['id' => '24', 'position' => 0, 'qty' => '3']]];

        $this->orderCreate->expects($this->once())
            ->method('addProduct')
            ->with(24, ['qty' => 3.0]);
        $this->orderCreate->expects($this->once())->method('saveQuote');
        $this->messageManager->expects($this->once())->method('addSuccessMessage');
        $this->messageManager->expects($this->never())->method('addWarningMessage');

        $this->controller->execute();
    }

    /**
     * The Configure dialog posts core's add-to-cart fields under the picker row; they reach the quote as the buy
     * request, and anything else in the row does not.
     */
    public function testTheDialogsChoicesAreThePostedBuyRequest(): void
    {
        $this->post = ['item' => [[
            'id' => '68',
            'qty' => '1',
            'super_attribute' => ['93' => '50', '144' => '167'],
            'options' => ['7' => 'Engraving', '8' => ['year' => '2026', 'month' => '9', 'day' => '26']],
            'custom_price' => '0.01',
        ]]];

        $this->orderCreate->expects($this->once())->method('addProduct')->with(68, [
            'qty' => 1.0,
            'super_attribute' => ['93' => '50', '144' => '167'],
            'options' => ['7' => 'Engraving', '8' => ['year' => '2026', 'month' => '9', 'day' => '26']],
        ]);

        $this->controller->execute();
    }

    public function testTheSameProductTwiceWithDifferentChoicesIsTwoLines(): void
    {
        $this->post = ['item' => [
            ['id' => '68', 'super_attribute' => ['93' => '50']],
            ['id' => '68', 'super_attribute' => ['93' => '58']],
        ]];

        $added = [];
        $this->orderCreate->expects($this->exactly(2))->method('addProduct')->willReturnCallback(
            function (int $id, array $request) use (&$added) {
                $added[] = $request['super_attribute']['93'];

                return $this->orderCreate;
            }
        );

        $this->controller->execute();

        self::assertSame(['50', '58'], $added);
    }

    /**
     * A row core refuses is named, and the success message counts only what went on the order.
     */
    public function testARefusedRowIsNamedAndNotCountedAsAdded(): void
    {
        $this->post = ['item' => [['id' => '24'], ['id' => '68']]];
        $this->names = [68 => 'Hero Hoodie'];

        $this->orderCreate->method('addProduct')->willReturnCallback(function (int $id) {
            if ($id === 68) {
                throw new LocalizedException(__('You need to choose options for your item.'));
            }

            return $this->orderCreate;
        });
        $this->messageManager->expects($this->once())->method('addErrorMessage')->with(
            $this->callback(static fn ($m): bool => (string) $m === 'Hero Hoodie: You need to choose options for your item.')
        );
        $this->messageManager->expects($this->once())->method('addSuccessMessage')->with(
            $this->callback(static fn ($m): bool => (string) $m === '1 product(s) were added to the order.')
        );

        $this->controller->execute();
    }

    protected function setUp(): void
    {
        $this->request = $this->createStub(HttpRequest::class);
        $this->request->method('getPost')->willReturnCallback(
            fn (string $name) => $this->post[$name] ?? null
        );

        $redirect = $this->createStub(Redirect::class);
        $redirect->method('setPath')->willReturn($redirect);
        $resultFactory = $this->createStub(ResultFactory::class);
        $resultFactory->method('create')->willReturn($redirect);

        $this->messageManager = $this->createMock(ManagerInterface::class);

        $quote = $this->createStub(Quote::class);
        $quote->method('isVirtual')->willReturn(true);
        $this->orderCreate = $this->createMock(OrderCreate::class);
        $this->orderCreate->method('getQuote')->willReturn($quote);

        $context = $this->createStub(Context::class);
        $context->method('getRequest')->willReturn($this->request);
        $context->method('getResultFactory')->willReturn($resultFactory);
        $context->method('getMessageManager')->willReturn($this->messageManager);

        $collection = $this->createStub(Collection::class);
        $collection->method('addAttributeToSelect')->willReturnSelf();
        $collection->method('addIdFilter')->willReturnSelf();
        $collection->method('getIterator')->willReturnCallback(function () {
            $products = [];
            foreach ($this->names as $id => $name) {
                $product = $this->createStub(Product::class);
                $product->method('getId')->willReturn($id);
                $product->method('getName')->willReturn($name);
                $products[] = $product;
            }

            return new \ArrayIterator($products);
        });
        $collectionFactory = $this->createStub(CollectionFactory::class);
        $collectionFactory->method('create')->willReturn($collection);

        $this->controller = new AddProducts(
            $context,
            $this->orderCreate,
            $this->createStub(PostedQuoteData::class),
            $collectionFactory
        );
    }
}
