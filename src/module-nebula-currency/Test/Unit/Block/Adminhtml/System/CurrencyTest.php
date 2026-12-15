<?php

declare(strict_types=1);

namespace Nebula\Currency\Test\Unit\Block\Adminhtml\System;

use Magento\CurrencySymbol\Block\Adminhtml\System\Currency\Rate\Matrix;
use Magento\CurrencySymbol\Block\Adminhtml\System\Currency\Rate\Services;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Element\Html\Select;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Nebula\Currency\Block\Adminhtml\System\Currency;

/**
 * The Currency Rates page keeps Magento's own block and swaps the template, so the POST payload
 * stays identical to stock (`rate[<base>][<target>]`, `rate_services`). Everything this subclass
 * adds is defensive plumbing between that decision and a template that has to render.
 *
 * WHAT ACTUALLY BREAKS HERE
 *
 * The three resolvers below all guard on `instanceof` and return null when the child is missing or
 * is not the type expected. That guard is the whole reason they exist: the parent's
 * `_prepareLayout()` adds `rates_matrix` and `import_services`, but a layout override, a disabled
 * module or a third-party plugin can remove or replace either, and the template then calls a method
 * on null. A fatal on the currency page is the loudest possible version of "the theme broke
 * something core owned".
 *
 * `getServicesSelectBlock()` is the one worth reading twice: it walks TWO levels, and the inner
 * child happens to share its parent's name (`import_services` inside `import_services`). A future
 * refactor that "simplifies" that to one lookup returns the wrapper rather than the `<select>`, and
 * the page renders a service picker with no options — no error, just a form that cannot import.
 *
 * `_prepareLayout()` is deliberately NOT covered: it delegates to the parent, which needs a booted
 * layout, and what this class adds there (removing three stock toolbar buttons) is asserted by the
 * browser suite where a real toolbar exists. Testing it here would mean mocking Magento's layout
 * into a shape that proves nothing about the real one.
 */
// The block() helper below is a partial double used purely as a stub — it configures two seams and
// asserts nothing about them, which PHPUnit 12 flags per test. The alternative is Magento's block
// Context, which needs a booted application to build.
#[AllowMockObjectsWithoutExpectations]
class CurrencyTest extends TestCase
{
    public function testTheTemplateIsTheNebulaOneAndNotTheStockForm(): void
    {
        $block = $this->block();

        $this->assertSame(
            'Nebula_Currency::currency/rates.phtml',
            (new \ReflectionClass(Currency::class))->getDefaultProperties()['_template'],
            'The whole point of the subclass is the template swap; the DI preference makes core\'s '
            . 'controller build this class by FQDN, so losing the template silently restores the '
            . 'stock page.'
        );
        $this->assertInstanceOf(Currency::class, $block);
    }

    public function testTheMatrixResolverReturnsTheChildWhenItIsTheExpectedType(): void
    {
        $matrix = $this->createStub(Matrix::class);
        $block = $this->block(['rates_matrix' => $matrix]);

        $this->assertSame($matrix, $block->getMatrixBlock());
    }

    /**
     * Missing and wrong-type both have to answer null, not "whatever was there". A layout override
     * that swaps the child for something else is the realistic case, and it is indistinguishable
     * from absence as far as the template is concerned.
     */
    public function testTheMatrixResolverAnswersNullWhenTheChildIsAbsentOrTheWrongType(): void
    {
        $this->assertNull($this->block()->getMatrixBlock());
        $this->assertNull(
            $this->block(['rates_matrix' => $this->createStub(AbstractBlock::class)])->getMatrixBlock()
        );
    }

    public function testTheServicesResolverAnswersTheChildOrNull(): void
    {
        $services = $this->createStub(Services::class);

        $this->assertSame($services, $this->block(['import_services' => $services])->getServicesBlock());
        $this->assertNull($this->block()->getServicesBlock());
        $this->assertNull(
            $this->block(['import_services' => $this->createStub(AbstractBlock::class)])->getServicesBlock()
        );
    }

    /**
     * Two levels down, through a child that shares its parent's name. This is the assertion that
     * would fail if someone flattened the lookup.
     */
    public function testTheServicesSelectIsFoundInsideTheServicesBlockAndNotBesideIt(): void
    {
        $select = $this->createStub(Select::class);

        $services = $this->createStub(Services::class);
        $services->method('getChildBlock')->willReturnCallback(
            static fn (string $name): ?Select => $name === 'import_services' ? $select : null
        );

        $this->assertSame($select, $this->block(['import_services' => $services])->getServicesSelectBlock());
    }

    public function testTheServicesSelectIsNullWhenEitherLevelIsMissing(): void
    {
        $this->assertNull($this->block()->getServicesSelectBlock(), 'outer level missing');

        $empty = $this->createStub(Services::class);
        $empty->method('getChildBlock')->willReturn(null);

        $this->assertNull(
            $this->block(['import_services' => $empty])->getServicesSelectBlock(),
            'inner level missing'
        );
    }

    /**
     * The form must still post to core's route. The subclass exists to restyle the page, not to
     * take over saving, and a changed action here would send rates to a controller that does not
     * exist while the form still looks correct.
     */
    public function testTheFormPostsToMagentosOwnSaveRatesRoute(): void
    {
        $block = $this->block();

        $this->assertSame('url:adminhtml/system_currency/saveRates', $block->getRatesFormAction());
    }

    public function testTheOptionsLinkDeepLinksIntoTheCurrencyConfigSection(): void
    {
        $this->assertSame(
            'url:adminhtml/system_config/edit?section=currency&_fragment=currency_options-link',
            $this->block()->getCurrencyOptionsUrl()
        );
    }

    /**
     * A partial double: the constructor needs Magento's block Context, which needs a booted
     * application, and none of the behaviour under test depends on it. `getChildBlock` and `getUrl`
     * are the two seams into the layout and the URL builder.
     *
     * @param array<string, mixed> $children
     */
    private function block(array $children = []): Currency
    {
        $block = $this->getMockBuilder(Currency::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getChildBlock', 'getUrl'])
            ->getMock();

        $block->method('getChildBlock')->willReturnCallback(
            static fn (string $name) => $children[$name] ?? false
        );
        $block->method('getUrl')->willReturnCallback(
            static function (string $route, array $params = []): string {
                $query = http_build_query($params);

                return 'url:' . $route . ($query !== '' ? '?' . urldecode($query) : '');
            }
        );

        return $block;
    }
}
