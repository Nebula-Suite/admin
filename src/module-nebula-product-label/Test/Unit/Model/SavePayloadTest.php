<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Test\Unit\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Framework\Model\Context;
use Magento\Framework\Registry;
use Nebula\ProductLabel\Api\V1\Data\LabelInterface;
use Nebula\ProductLabel\Model\Label;
use Nebula\ProductLabel\Model\LabelImage;
use Nebula\ProductLabel\Model\PositionPool;
use Nebula\ProductLabel\Model\ResourceModel\Label as LabelResource;
use Nebula\ProductLabel\Model\SavePayload;
use Nebula\ProductLabel\Model\Source\SourceMatcherInterface;
use Nebula\ProductLabel\Model\SourcePool;
use Nebula\ProductLabel\Model\StoreTime;
use PHPUnit\Framework\TestCase;

class SavePayloadTest extends TestCase
{
    private SavePayload $payload;

    private StoreTime $storeTime;

    private LabelImage $image;

    protected function setUp(): void
    {
        $timezone = $this->createStub(TimezoneInterface::class);
        $timezone->method('getConfigTimezone')->willReturn('Europe/Amsterdam');

        $image = $this->createStub(LabelImage::class);
        $image->method('fromPost')->willReturnCallback(
            static fn (mixed $posted, ?string $stored): ?string => is_array($posted) ? 'nebula/product_label/sale.png' : $stored
        );

        $this->storeTime = new StoreTime($timezone);
        $this->image = $image;
        $this->payload = $this->payloadWith(LabelInterface::SOURCES);
    }

    public function testASourceTheFormDoesNotOfferIsRefused(): void
    {
        $this->expectException(LocalizedException::class);
        $this->payload->applyTo($this->label(), $this->post(['source' => 'conditions']));
    }

    public function testASourceAnotherModuleRegistersIsSavedAndReadBack(): void
    {
        $label = $this->label();

        $this->payloadWith([...LabelInterface::SOURCES, 'conditions'])
            ->applyTo($label, $this->post(['source' => 'conditions']));

        self::assertSame('conditions', $label->getSource());
        self::assertTrue($label->isAutomatic());
    }

    public function testALabelWithoutASourceReadsAsManual(): void
    {
        self::assertSame(LabelInterface::SOURCE_MANUAL, $this->label()->getSource());
    }

    /**
     * @param string[] $sources
     * @return SavePayload
     */
    private function payloadWith(array $sources): SavePayload
    {
        return new SavePayload(
            $this->storeTime,
            $this->image,
            new SourcePool(array_fill_keys($sources, $this->createStub(SourceMatcherInterface::class))),
            new PositionPool(array_fill_keys(LabelInterface::POSITIONS, ''))
        );
    }

    public function testAFullPostLandsOnTheLabel(): void
    {
        $label = $this->label();

        $this->payload->applyTo($label, $this->post([
            'customer_group_ids' => ['0', '1'],
            'product_ids' => '12,7,12,abc,0',
            'active_from' => '2026-11-27 09:00',
            'surface_pdp' => '0',
        ]));

        self::assertSame('Black Friday', $label->getName());
        self::assertSame('error', $label->getTone());
        self::assertSame([0, 1], $label->getCustomerGroupIds());
        self::assertSame([12, 7], $label->getProductIds());
        self::assertSame(['listing'], $label->getSurfaces());
        self::assertSame('2026-11-27 08:00:00', $label->getActiveFrom());
    }

    public function testAColourOutsideThePaletteIsRefused(): void
    {
        $this->expectException(LocalizedException::class);

        $this->payload->applyTo($this->label(), $this->post(['tone' => '#ff0000']));
    }

    public function testAValueTheFormDoesNotOfferIsRefused(): void
    {
        $this->expectException(LocalizedException::class);

        $this->payload->applyTo($this->label(), $this->post(['position' => 'center']));
    }

    public function testAnEmptiedPickerClearsTheProducts(): void
    {
        $label = $this->label();
        $label->setProductIds([5]);

        $post = $this->post();
        unset($post['product_ids']);
        $this->payload->applyTo($label, $post);

        self::assertSame([], $label->getProductIds());
    }

    public function testAnUnpostedColumnKeepsItsValue(): void
    {
        $label = $this->label();
        $label->setType(LabelInterface::TYPE_IMAGE);
        $label->setImage('nebula/product_label/kept.png');

        $post = $this->post(['type' => 'image']);
        unset($post['image']);
        $this->payload->applyTo($label, $post);

        self::assertSame('nebula/product_label/kept.png', $label->getImage());
    }

    public function testNoStoreViewIsRefused(): void
    {
        $post = $this->post();
        unset($post['store_id']);

        $this->expectException(LocalizedException::class);
        $this->payload->applyTo($this->label(), $post);
    }

    public function testALabelShownNowhereIsRefused(): void
    {
        $this->expectException(LocalizedException::class);

        $this->payload->applyTo($this->label(), $this->post(['surface_listing' => '0', 'surface_pdp' => '0']));
    }

    public function testEverySurfaceFitsTheColumn(): void
    {
        $label = $this->label();

        $this->payload->applyTo($label, $this->post([
            'surface_cart' => '1',
            'surface_minicart' => '1',
            'surface_checkout' => '1',
        ]));

        self::assertSame(LabelInterface::SURFACES_ALL, $label->getSurfaces());
        self::assertLessThanOrEqual(64, strlen((string) $label->getData(LabelInterface::SURFACES)));
    }

    public function testAWindowThatEndsBeforeItStartsIsRefused(): void
    {
        $this->expectException(LocalizedException::class);

        $this->payload->applyTo($this->label(), $this->post([
            'active_from' => '2026-11-28 00:00',
            'active_to' => '2026-11-27 00:00',
        ]));
    }

    public function testAnEmptyDateMeansNoBoundary(): void
    {
        $label = $this->label();
        $label->setActiveTo('2026-01-01 00:00:00');

        $this->payload->applyTo($label, $this->post(['active_to' => '']));

        self::assertNull($label->getActiveTo());
    }

    public function testATextLabelNeedsText(): void
    {
        $this->expectException(LocalizedException::class);

        $this->payload->applyTo($this->label(), $this->post(['text' => '  ']));
    }

    public function testAnImageLabelNeedsAnImage(): void
    {
        $post = $this->post(['type' => 'image']);
        unset($post['image']);

        $this->expectException(LocalizedException::class);
        $this->payload->applyTo($this->label(), $post);
    }

    private function label(): Label
    {
        $resource = $this->createStub(LabelResource::class);
        $resource->method('getIdFieldName')->willReturn('label_id');

        return new Label($this->createStub(Context::class), $this->createStub(Registry::class), $resource);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function post(array $overrides = []): array
    {
        return array_merge([
            'label_id' => '99',
            'name' => 'Black Friday',
            'is_active' => '1',
            'store_id' => ['0'],
            'priority' => '10',
            'type' => 'text',
            'text' => '{discount_percent}% off',
            'tone' => 'error',
            'shape' => 'pill',
            'position' => 'top-end',
            'surface_listing' => '1',
            'surface_pdp' => '1',
            'source' => 'manual',
            'product_ids' => '',
        ], $overrides);
    }
}
