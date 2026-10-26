<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Plugin\Catalog;

use Magento\Backend\Model\View\Result\Redirect;
use Magento\Backend\Model\View\Result\RedirectFactory;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Controller\Adminhtml\Product\Save;
use Magento\Catalog\Model\Product;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Message\ManagerInterface;
use Nebula\Theme\Model\Product\SaveGuard\SectionPreserverInterface;
use Nebula\Theme\Plugin\Catalog\PreserveUnrenderedProductSections;
use Nebula\Theme\Test\Unit\Model\Product\SaveGuard\PostBackedRequest;
use PHPUnit\Framework\TestCase;

class PreserveUnrenderedProductSectionsTest extends TestCase
{
    use PostBackedRequest;

    /** @var list<string> */
    private array $ran = [];

    public function testEverySectionTheFormDidNotRenderIsPreserved(): void
    {
        $result = $this->guard()->aroundExecute(
            $this->save(['nebula_form_id' => 'catalog_product_edit', 'id' => '45', 'nebula_sections' => ['bundle']]),
            fn () => $this->createStub(ResultInterface::class)
        );

        self::assertSame(['grouped', 'downloadable'], $this->ran);
        self::assertInstanceOf(ResultInterface::class, $result);
    }

    public function testAPostFromAnotherFormIsLeftToCore(): void
    {
        $this->guard()->aroundExecute(
            $this->save(['id' => '45']),
            fn () => $this->createStub(ResultInterface::class)
        );

        self::assertSame([], $this->ran);
    }

    public function testARefusalReturnsToTheEditPageWithoutSaving(): void
    {
        $messages = $this->createMock(ManagerInterface::class);
        $messages->expects(self::once())->method('addErrorMessage')->with('The bundle items did not load');
        $redirect = $this->createMock(Redirect::class);
        $redirect->expects(self::once())->method('setPath')
            ->with('catalog/*/edit', ['id' => 46, 'store' => 0, '_current' => true])->willReturnSelf();
        $factory = $this->createStub(RedirectFactory::class);
        $factory->method('create')->willReturn($redirect);

        $refusing = $this->createStub(SectionPreserverInterface::class);
        $refusing->method('preserve')->willThrowException(new LocalizedException(__('The bundle items did not load')));
        $guard = new PreserveUnrenderedProductSections($this->repository(), $messages, $factory, ['bundle' => $refusing]);

        $result = $guard->aroundExecute(
            $this->save(['nebula_form_id' => 'catalog_product_edit', 'id' => '46']),
            function (): never {
                self::fail('core must not save after a refusal');
            }
        );

        self::assertSame($redirect, $result);
    }

    private function guard(): PreserveUnrenderedProductSections
    {
        $preservers = [];
        foreach (['grouped', 'bundle', 'downloadable'] as $section) {
            $preserver = $this->createStub(SectionPreserverInterface::class);
            $preserver->method('preserve')->willReturnCallback(function () use ($section): void {
                $this->ran[] = $section;
            });
            $preservers[$section] = $preserver;
        }

        return new PreserveUnrenderedProductSections(
            $this->repository(),
            $this->createStub(ManagerInterface::class),
            $this->createStub(RedirectFactory::class),
            $preservers
        );
    }

    private function repository(): ProductRepositoryInterface
    {
        $repository = $this->createStub(ProductRepositoryInterface::class);
        $repository->method('getById')->willReturn($this->createStub(Product::class));

        return $repository;
    }

    /**
     * @param array<string, mixed> $post
     * @return \Magento\Catalog\Controller\Adminhtml\Product\Save
     */
    private function save(array $post): Save
    {
        $save = $this->createStub(Save::class);
        $save->method('getRequest')->willReturn($this->request($post));

        return $save;
    }
}
