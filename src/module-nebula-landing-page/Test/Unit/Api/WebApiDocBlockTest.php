<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Test\Unit\Api;

use PHPUnit\Framework\TestCase;

/**
 * Magento reads web API types from doc blocks. One missing tag stops the whole SOAP service
 * description from being generated, so every web API interface in this repository is checked.
 */
class WebApiDocBlockTest extends TestCase
{
    public function testEveryWebApiInterfaceDeclaresItsTypes(): void
    {
        $queue = $this->serviceInterfaces();
        $seen = [];
        $missing = [];
        while ($queue !== []) {
            $class = array_pop($queue);
            if (isset($seen[$class])) {
                continue;
            }
            $seen[$class] = true;
            foreach ((new \ReflectionClass($class))->getMethods() as $method) {
                if (!str_starts_with($method->class, 'Nebula\\')) {
                    continue;
                }
                $doc = (string) $method->getDocComment();
                $name = $method->class . '::' . $method->getName() . '()';
                if (!str_contains($doc, '@return ')) {
                    $missing[] = $name . ' @return';
                }
                foreach ($method->getParameters() as $parameter) {
                    if (!preg_match('/@param\s[^\n]*\$' . $parameter->getName() . '\b/', $doc)) {
                        $missing[] = $name . ' @param $' . $parameter->getName();
                    }
                }
                preg_match_all('/@(?:param|return)\s+\\\\?(Nebula\\\\[\w\\\\]+)/', $doc, $types);
                array_push($queue, ...$types[1]);
            }
        }

        $this->assertNotEmpty($seen);
        $this->assertSame([], array_values(array_unique($missing)));
    }

    /**
     * @return string[]
     */
    private function serviceInterfaces(): array
    {
        $classes = [];
        foreach (glob(dirname(__DIR__, 4) . '/*/etc/webapi.xml') ?: [] as $file) {
            foreach (simplexml_load_file($file)->xpath('//service') as $service) {
                $classes[] = (string) $service['class'];
            }
        }

        return $classes;
    }
}
