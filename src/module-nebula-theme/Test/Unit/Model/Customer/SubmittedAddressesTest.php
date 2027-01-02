<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Customer;

use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\AddressInterface;
use Magento\Customer\Api\Data\AddressInterfaceFactory;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Model\Address;
use Magento\Customer\Model\Address\Mapper;
use Magento\Customer\Model\AddressFactory;
use Magento\Customer\Model\Metadata\Form;
use Magento\Customer\Model\Metadata\FormFactory;
use Magento\Framework\Api\DataObjectHelper;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Exception\LocalizedException;
use Nebula\Theme\Model\Customer\SubmittedAddresses;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class SubmittedAddressesTest extends TestCase
{
    public function testAFormWithoutAddressChangesTouchesNothing(): void
    {
        self::assertSame(['save' => [], 'remove' => []], $this->read(null));
        self::assertSame(['save' => [], 'remove' => []], $this->read(['removed' => []]));
    }

    public function testMovingTheDefaultSavesOnlyTheNewDefault(): void
    {
        $new = $this->address(8);
        $new->expects(self::once())->method('setIsDefaultBilling')->with(true);
        $new->expects(self::once())->method('setIsDefaultShipping')->with(false);

        $changes = $this->read(['default_billing' => '8'], [$this->address(7), $new]);

        self::assertSame([$new], $changes['save']);
    }

    public function testClearingTheDefaultSavesTheAddressThatHadIt(): void
    {
        $old = $this->address(7);
        $old->expects(self::once())->method('setIsDefaultBilling')->with(false);

        self::assertSame([$old], $this->read(['default_billing' => ''], [$old, $this->address(8)])['save']);
    }

    public function testAnEditedAddressKeepsTheDefaultItHas(): void
    {
        $edited = $this->address(7);
        $edited->expects(self::once())->method('setIsDefaultBilling')->with(true);

        $this->read(['changed' => ['7' => ['city' => 'Gouda']]], [$edited]);
    }

    public function testOnlyAnAddressOfThisCustomerIsRemoved(): void
    {
        $changes = $this->read(['removed' => ['7', '99'], 'default_billing' => ''], [$this->address(7)]);

        self::assertSame(['save' => [], 'remove' => [7]], $changes);
    }

    public function testAnAddressOfAnotherCustomerIsRefused(): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('no longer exists');

        $this->read(['changed' => ['99' => ['city' => 'Gouda']]], [$this->address(7)]);
    }

    public function testAnAddressMagentoRefusesIsReported(): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('"postcode" is required.');

        $this->read(['changed' => ['7' => ['postcode' => '']]], [$this->address(7)], ['"postcode" is required.']);
    }

    /**
     * @param mixed[]|null $submitted
     * @param \Magento\Customer\Api\Data\AddressInterface[] $stored Address 7 is the default billing address.
     * @param string[]|bool $validation
     * @return array{save: \Magento\Customer\Api\Data\AddressInterface[], remove: int[]}
     */
    private function read(?array $submitted, array $stored = [], array|bool $validation = true): array
    {
        $request = $this->createMock(RequestInterface::class);
        $request->method('getParam')->with(SubmittedAddresses::FIELD)->willReturn($submitted);

        $customer = $this->createMock(CustomerInterface::class);
        $customer->method('getAddresses')->willReturn($stored);
        $customer->method('getDefaultBilling')->willReturn('7');
        $repository = $this->createMock(CustomerRepositoryInterface::class);
        $repository->method('getById')->willReturn($customer);

        $form = $this->createMock(Form::class);
        $form->method('prepareRequest')->willReturn($request);
        $form->method('extractData')->willReturn([]);
        $form->method('validateData')->willReturn(true);
        $formFactory = $this->createMock(FormFactory::class);
        $formFactory->method('create')->willReturn($form);

        $model = $this->createMock(Address::class);
        $model->method('updateData')->willReturnSelf();
        $model->method('validate')->willReturn($validation);
        $addressFactory = $this->createMock(AddressFactory::class);
        $addressFactory->method('create')->willReturn($model);

        $mapper = $this->createMock(Mapper::class);
        $mapper->method('toFlatArray')->willReturn([]);

        return (new SubmittedAddresses(
            $repository,
            $this->createMock(AddressInterfaceFactory::class),
            $addressFactory,
            $mapper,
            $formFactory,
            $this->createMock(DataObjectHelper::class)
        ))->read($request, 3);
    }

    /**
     * @param int $id
     * @return \Magento\Customer\Api\Data\AddressInterface&\PHPUnit\Framework\MockObject\MockObject
     */
    private function address(int $id): AddressInterface&MockObject
    {
        $address = $this->createMock(AddressInterface::class);
        $address->method('getId')->willReturn($id);

        return $address;
    }
}
