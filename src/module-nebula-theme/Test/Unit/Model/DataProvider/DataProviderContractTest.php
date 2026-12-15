<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\DataProvider;

use PHPUnit\Framework\TestCase;
use Nebula\Component\Api\V1\DataProviderInterface;
use Nebula\Component\Api\V1\FormDataProviderInterface;
use Nebula\Component\Api\V1\GridDataProviderInterface;

/**
 * One structural test over all 35 data providers rather than 35 near-identical ones, so a
 * thirty-sixth is covered the moment it is written.
 *
 * Data providers are the seam that makes Nebula's forms and grids definition-driven: a JSON
 * definition names a provider by an alias, and `di.xml` maps that alias to a class. Neither half
 * checks the other. An alias with no class is a page that renders empty; a class with no alias is a
 * provider nobody can reach, which reads as coverage in a file listing and is dead code.
 *
 * Both failures are silent, and both are the kind that survives a rename. The compiler does not see
 * a string in a di.xml `<item>`, and a definition-driven page has no controller to fail loudly.
 *
 * The one interface that is enforced is the base `DataProviderInterface`: `DataProviderRegistry`
 * checks it with `instanceof` and refuses anything else. The two sub-interfaces are conventions
 * rather than gates — nothing type-hints them — which is exactly why the grid one is worth locking
 * down here while it is still consistent.
 */
class DataProviderContractTest extends TestCase
{
    private const NAMESPACE_PREFIX = 'Nebula\\Theme\\Model\\DataProvider\\';

    /**
     * Every class in the directory is registered under some alias. A provider nobody can name is
     * unreachable code that looks, from a directory listing or a coverage report, exactly like a
     * feature.
     */
    public function testEveryDataProviderInTheModuleIsRegisteredUnderAnAlias(): void
    {
        $registered = array_values($this->bindings());

        $unregistered = array_values(array_diff($this->providerClassesOnDisk(), $registered));

        $this->assertSame([], $unregistered, 'Unreachable providers: no alias maps to them.');
    }

    /**
     * And the reverse: every alias points at a class that exists. A renamed class leaves an alias
     * behind, and the page that names it renders with no data rather than erroring.
     */
    public function testEveryRegisteredAliasPointsAtAClassThatExists(): void
    {
        $missing = [];
        foreach ($this->bindings() as $alias => $class) {
            if (!class_exists($class)) {
                $missing[$alias] = $class;
            }
        }

        $this->assertSame([], $missing);
    }

    /**
     * Every provider implements the contract its callers type-hint. `getData()` is called through
     * the interface, so a class that merely happens to have the method is a fatal at the point of
     * use.
     */
    public function testEveryProviderImplementsTheDataProviderContract(): void
    {
        $offenders = [];
        foreach ($this->bindings() as $alias => $class) {
            if (!is_a($class, DataProviderInterface::class, true)) {
                $offenders[$alias] = $class;
            }
        }

        $this->assertSame([], $offenders);
    }

    /**
     * Every `.grid` alias resolves to a provider that declares itself a grid provider. Nothing
     * enforces this at runtime, which is the reason to lock it here: the marker is the only thing
     * distinguishing a provider that returns `['items', 'totalCount']` from one that returns a flat
     * field map, and a listing handed the latter renders as an empty grid rather than an error.
     *
     * It is currently 7 for 7, so this test starts green and stays that way only if the convention
     * is kept.
     */
    public function testEveryGridAliasResolvesToAProviderThatDeclaresItselfOne(): void
    {
        $mismatched = [];

        foreach ($this->bindings() as $alias => $class) {
            if (str_ends_with($alias, '.grid') && !is_a($class, GridDataProviderInterface::class, true)) {
                $mismatched[$alias] = $class;
            }
        }

        $this->assertSame([], $mismatched);
    }

    /**
     * The form marker is NOT the same story, and this pins the discrepancy rather than asserting a
     * rule the code does not follow.
     *
     * `FormDataProviderInterface` adds nothing to the base interface and nothing type-hints it, so
     * a form provider that implements only `DataProviderInterface` works either way. The module's
     * form providers are split down the middle on it, and `NebulaCrudGenerator` emits the marker
     * into every provider it generates — so a reader who met the generator's output first would
     * reasonably conclude the marker was required.
     *
     * This asserts the split rather than either rule, so it fails the moment the estate settles on
     * one, which is when somebody should replace it with the rule that won. Deciding between "make
     * it uniform" and "delete the two empty interfaces" is a design call, not a test fix.
     */
    public function testTheFormMarkerInterfaceIsAConventionThatIsNotUniformlyApplied(): void
    {
        $withMarker = [];
        $withoutMarker = [];

        foreach ($this->bindings() as $alias => $class) {
            if (!str_ends_with($alias, '.form')) {
                continue;
            }

            if (is_a($class, FormDataProviderInterface::class, true)) {
                $withMarker[] = $alias;
            } else {
                $withoutMarker[] = $alias;
            }
        }

        $this->assertNotSame([], $withoutMarker, 'The marker became mandatory: replace this with that rule.');
        $this->assertNotSame([], $withMarker, 'The marker was dropped everywhere: delete it and this test.');
    }

    /**
     * Aliases are unique. Two `<item>` nodes with the same name is a silent overwrite in Magento's
     * config merge, so the second provider wins and the first is simply never called.
     */
    public function testNoAliasIsDeclaredTwice(): void
    {
        $names = [];
        foreach ($this->registryNodes() as $item) {
            $names[] = (string) $item['name'];
        }

        $this->assertSame(
            array_values(array_unique($names)),
            $names,
            'A repeated alias is an overwrite the config merge performs silently.'
        );
    }

    /**
     * Every provider's `getData()` matches the interface, argument for argument. It is called with
     * a config array and optional params, so a provider that made the second argument required, or
     * narrowed either type, is a TypeError on the page that uses it and nowhere else.
     */
    public function testEveryProvidersGetDataMatchesTheInterfaceSignature(): void
    {
        foreach ($this->bindings() as $alias => $class) {
            $method = new \ReflectionMethod($class, 'getData');
            $parameters = $method->getParameters();

            $this->assertCount(2, $parameters, sprintf('%s takes config and params.', $alias));
            $this->assertSame('array', (string) $parameters[0]->getType(), $alias);
            $this->assertSame('array', (string) $parameters[1]->getType(), $alias);
            $this->assertTrue($parameters[1]->isOptional(), sprintf('%s: params is optional.', $alias));
            $this->assertSame('array', (string) $method->getReturnType(), $alias);
        }
    }

    /**
     * The aliases as they appear in `di.xml`, keyed by alias. Read from the file rather than from a
     * compiled container, because the string in the file is the thing that can be wrong.
     *
     * @return array<string, string>
     */
    private function bindings(): array
    {
        $bindings = [];
        foreach ($this->registryNodes() as $item) {
            $class = trim((string) $item);
            if (str_starts_with($class, self::NAMESPACE_PREFIX)) {
                $bindings[(string) $item['name']] = $class;
            }
        }

        $this->assertNotSame([], $bindings, 'The registry block was not found; this test would pass vacuously.');

        return $bindings;
    }

    /**
     * @return list<\SimpleXMLElement>
     */
    private function registryNodes(): array
    {
        $di = simplexml_load_file(dirname(__DIR__, 4) . '/etc/di.xml');
        $this->assertInstanceOf(\SimpleXMLElement::class, $di);

        return $di->xpath(
            '//type[@name="Nebula\Component\Model\Registry\DataProviderRegistry"]'
            . '/arguments/argument[@name="bindings"]/item'
        ) ?: [];
    }

    /**
     * @return list<string>
     */
    private function providerClassesOnDisk(): array
    {
        $classes = [];
        foreach (glob(dirname(__DIR__, 4) . '/Model/DataProvider/*.php') ?: [] as $file) {
            $classes[] = self::NAMESPACE_PREFIX . basename($file, '.php');
        }

        sort($classes);
        $this->assertNotSame([], $classes, 'No providers found on disk; this test would pass vacuously.');

        return $classes;
    }
}
