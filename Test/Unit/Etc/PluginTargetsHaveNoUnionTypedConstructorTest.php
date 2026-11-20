<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\Etc;

use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionUnionType;

/**
 * The compiled interceptor generator (creatuity/magento2-interceptors) calls getName() on every
 * constructor parameter type of a class that carries a plugin, which throws on a union type and
 * turns every page that builds the class into a 500. Unit tests never generate an interceptor,
 * so this asks the same question by reflection.
 */
final class PluginTargetsHaveNoUnionTypedConstructorTest extends TestCase
{
    public function testNoPluginTargetTakesAUnionTypedConstructorParameter(): void
    {
        $offenders = [];

        foreach ($this->pluginTargets() as $class => $file) {
            if (!class_exists($class)) {
                continue;
            }

            $constructor = (new ReflectionClass($class))->getConstructor();
            foreach ($constructor?->getParameters() ?? [] as $parameter) {
                if ($parameter->getType() instanceof ReflectionUnionType) {
                    $offenders[] = sprintf('%s::$%s (plugin declared in %s)', $class, $parameter->getName(), $file);
                }
            }
        }

        self::assertSame([], $offenders, "Compiled interceptors cannot handle:\n" . implode("\n", $offenders));
    }

    /**
     * @return array<string, string> class name => di.xml that attaches a plugin to it
     */
    private function pluginTargets(): array
    {
        $targets = [];
        $root = dirname(__DIR__, 4);

        foreach (glob($root . '/*/etc/{,*/}di.xml', GLOB_BRACE) ?: [] as $file) {
            $xml = simplexml_load_file($file);
            foreach ($xml->type ?? [] as $type) {
                if (isset($type->plugin)) {
                    $targets[ltrim((string) $type['name'], '\\')] = $file;
                }
            }
        }

        return $targets;
    }
}
