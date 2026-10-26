<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Test\Unit\Model\DataProvider;

use Nebula\ProductLabel\Api\V1\LabelRepositoryInterface;
use Nebula\ProductLabel\Model\DataProvider\LabelFormDataProvider;
use Nebula\ProductLabel\Model\FormDataKeeper;
use Nebula\ProductLabel\Model\LabelImage;
use Nebula\ProductLabel\Model\StoreTime;
use PHPUnit\Framework\TestCase;

class LabelFormDataProviderTest extends TestCase
{
    public function testDataKeptFromAFailedSaveFillsTheNewForm(): void
    {
        $formData = $this->createStub(FormDataKeeper::class);
        $formData->method('take')->willReturn(['name' => 'Black Friday']);

        $provider = new LabelFormDataProvider(
            $this->createStub(LabelRepositoryInterface::class),
            $this->createStub(StoreTime::class),
            $this->createStub(LabelImage::class),
            $formData
        );

        self::assertSame(['name' => 'Black Friday'], $provider->getData([], []));
    }
}
