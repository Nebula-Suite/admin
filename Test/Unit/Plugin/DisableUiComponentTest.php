<?php

declare(strict_types=1);

namespace Nebula\UiRemoval\Test\Unit\Plugin;

use Magento\Framework\View\Layout\Element;
use Magento\Framework\View\Layout\Generator\Context as GeneratorContext;
use Magento\Framework\View\Layout\Reader\Context as ReaderContext;
use Magento\Framework\View\Layout\Generator\UiComponent as GeneratorUiComponent;
use Magento\Framework\View\Layout\Reader\UiComponent as ReaderUiComponent;
use Magento\Framework\View\Layout\ScheduledStructure;
use PHPUnit\Framework\TestCase;
use Nebula\Component\Model\Definition\Loader;
use Nebula\UiRemoval\Plugin\DisableUiComponentGenerator;
use Nebula\UiRemoval\Plugin\DisableUiComponentReader;

/**
 * The two plugins that stop a stock UI Component rendering underneath a Nebula
 * page.
 *
 * The failure mode is asymmetric, which is why this is worth real tests. Too
 * little suppression means a Nebula grid and the stock grid it replaces both
 * render — visible, annoying, obvious. Too much means every admin screen Nebula
 * does *not* reimplement renders empty, and there are far more of those than
 * there are replacements. So what is asserted is mostly the negative: a
 * component with no Nebula definition must be left completely alone.
 *
 * The two must also agree. The reader stops a component being scheduled and the
 * generator drops anything already scheduled; if their answers ever diverge, one
 * of the two failures above happens on exactly the pages they disagree about.
 */
class DisableUiComponentTest extends TestCase
{
    /** @param list<string> $replaced component names Nebula ships a definition for */
    private function loader(array $replaced): Loader
    {
        $loader = $this->createStub(Loader::class);
        $loader->method('load')->willReturnCallback(
            static fn (string $type, string $name): array
                => in_array($name, $replaced, true) ? ['fieldsets' => []] : []
        );

        return $loader;
    }

    private function element(string $name): Element
    {
        return new Element(sprintf('<uiComponent name="%s"/>', $name));
    }

    // -------------------------------------------------------------- reader

    /**
     * The case that keeps the rest of the admin working. Core's reader must run
     * for anything Nebula has not replaced.
     */
    public function testAComponentWithNoNebulaDefinitionIsReadNormally(): void
    {
        $plugin = new DisableUiComponentReader($this->loader(['product_listing']));
        $subject = $this->createStub(ReaderUiComponent::class);
        $context = $this->createStub(ReaderContext::class);
        $called = false;

        $plugin->aroundInterpret(
            $subject,
            static function () use (&$called): void {
                $called = true;
            },
            $context,
            $this->element('some_third_party_listing')
        );

        $this->assertTrue($called, 'a non-replaced component must still be read, or its page renders empty');
    }

    public function testAReplacedComponentIsNotRead(): void
    {
        $plugin = new DisableUiComponentReader($this->loader(['product_listing']));
        $called = false;

        $plugin->aroundInterpret(
            $this->createStub(ReaderUiComponent::class),
            static function () use (&$called): void {
                $called = true;
            },
            $this->createStub(ReaderContext::class),
            $this->element('product_listing')
        );

        $this->assertFalse($called, 'the stock component would otherwise render under the Nebula one');
    }

    /**
     * A `<uiComponent>` with no name cannot be matched against a definition.
     * Treating the empty string as "no replacement" is the safe direction:
     * it renders, rather than vanishing.
     */
    public function testAnUnnamedComponentIsReadRatherThanSkipped(): void
    {
        $plugin = new DisableUiComponentReader($this->loader([]));
        $called = false;

        $plugin->aroundInterpret(
            $this->createStub(ReaderUiComponent::class),
            static function () use (&$called): void {
                $called = true;
            },
            $this->createStub(ReaderContext::class),
            new Element('<uiComponent/>')
        );

        $this->assertTrue($called);
    }

    /** A form definition counts as a replacement just as a grid one does. */
    public function testAFormDefinitionAlsoSuppresses(): void
    {
        $loader = $this->createStub(Loader::class);
        $loader->method('load')->willReturnCallback(
            static fn (string $type, string $name): array => $type === 'form' ? ['fieldsets' => []] : []
        );
        $called = false;

        (new DisableUiComponentReader($loader))->aroundInterpret(
            $this->createStub(ReaderUiComponent::class),
            static function () use (&$called): void {
                $called = true;
            },
            $this->createStub(ReaderContext::class),
            $this->element('cms_block_form')
        );

        $this->assertFalse($called);
    }

    public function testTheSubjectIsAlwaysReturnedUnchanged(): void
    {
        $plugin = new DisableUiComponentReader($this->loader(['product_listing']));
        $subject = $this->createStub(ReaderUiComponent::class);

        $this->assertSame(
            $subject,
            $plugin->aroundInterpret(
                $subject,
                static fn () => null,
                $this->createStub(ReaderContext::class),
                $this->element('product_listing')
            )
        );
    }

    // ----------------------------------------------------------- generator

    /**
     * @param array<string, array{0: string}> $elements
     * @return array{DisableUiComponentGenerator, ScheduledStructure, ReaderContext}
     */
    private function generator(array $elements, array $replaced): array
    {
        $structure = new ScheduledStructure(['scheduledElements' => $elements]);

        $readerContext = $this->createStub(ReaderContext::class);
        $readerContext->method('getScheduledStructure')->willReturn($structure);

        return [new DisableUiComponentGenerator($this->loader($replaced)), $structure, $readerContext];
    }

    public function testAScheduledReplacedComponentIsDropped(): void
    {
        [$plugin, $structure, $readerContext] = $this->generator(
            ['product_listing' => ['uiComponent'], 'other_listing' => ['uiComponent']],
            ['product_listing']
        );

        $plugin->aroundProcess(
            $this->createStub(GeneratorUiComponent::class),
            fn () => $this->createStub(GeneratorUiComponent::class),
            $readerContext,
            $this->createStub(GeneratorContext::class)
        );

        $this->assertArrayNotHasKey('product_listing', $structure->getElements());
        $this->assertArrayHasKey('other_listing', $structure->getElements());
    }

    /**
     * Blocks, containers and everything else scheduled alongside must survive.
     * An element type check that ever went missing would empty the whole page.
     */
    public function testOnlyUiComponentsAreEverDropped(): void
    {
        [$plugin, $structure, $readerContext] = $this->generator(
            ['product_listing' => ['block'], 'page_container' => ['container']],
            ['product_listing', 'page_container']
        );

        $plugin->aroundProcess(
            $this->createStub(GeneratorUiComponent::class),
            fn () => $this->createStub(GeneratorUiComponent::class),
            $readerContext,
            $this->createStub(GeneratorContext::class)
        );

        $this->assertSame(
            ['product_listing', 'page_container'],
            array_keys($structure->getElements()),
            'a block named like a replaced component is still a block'
        );
    }

    public function testTheGeneratorAlwaysProceeds(): void
    {
        [$plugin, , $readerContext] = $this->generator(['product_listing' => ['uiComponent']], ['product_listing']);
        $expected = $this->createStub(GeneratorUiComponent::class);

        $result = $plugin->aroundProcess(
            $this->createStub(GeneratorUiComponent::class),
            static fn (): GeneratorUiComponent => $expected,
            $readerContext,
            $this->createStub(GeneratorContext::class)
        );

        $this->assertSame($expected, $result, 'suppression must not stop the rest of the layout generating');
    }

    /**
     * The agreement test. Reader and generator answer the same question, so
     * they must answer it the same way — a component the reader lets through
     * must not be dropped by the generator, and vice versa.
     */
    public function testTheTwoPluginsAgreeOnTheSameComponent(): void
    {
        foreach (['product_listing' => true, 'some_third_party_listing' => false] as $name => $replaced) {
            $readerSkipped = true;
            (new DisableUiComponentReader($this->loader(['product_listing'])))->aroundInterpret(
                $this->createStub(ReaderUiComponent::class),
                static function () use (&$readerSkipped): void {
                    $readerSkipped = false;
                },
                $this->createStub(ReaderContext::class),
                $this->element((string) $name)
            );

            [$plugin, $structure, $readerContext] = $this->generator(
                [(string) $name => ['uiComponent']],
                ['product_listing']
            );
            $plugin->aroundProcess(
                $this->createStub(GeneratorUiComponent::class),
                fn () => $this->createStub(GeneratorUiComponent::class),
                $readerContext,
                $this->createStub(GeneratorContext::class)
            );
            $generatorDropped = !array_key_exists((string) $name, $structure->getElements());

            $this->assertSame($replaced, $readerSkipped, sprintf('reader disagrees on %s', $name));
            $this->assertSame($replaced, $generatorDropped, sprintf('generator disagrees on %s', $name));
        }
    }
}
