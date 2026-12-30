<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Test\Unit;

use Magento\Email\Model\Template\Filter;
use Magento\Framework\Escaper;
use Magento\Framework\Filter\Template;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Reads the translations that the text editor (web/ts/email/emailTextEdit.ts) writes with Magento's
 * own directive reader. The Vitest suite checks that the editor writes exactly these directives.
 */
class EmailTextReadBackTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function editedDirectives(): iterable
    {
        $json = (string)file_get_contents(__DIR__ . '/_files/edited-trans.json');
        foreach (json_decode($json, true, 512, JSON_THROW_ON_ERROR) as $case) {
            yield $case['name'] => [$case['edited'], $case['typed'], $case['isHtml']];
        }
    }

    #[DataProvider('editedDirectives')]
    public function testMagentoPrintsTheTypedText(string $edited, string $typed, bool $isHtml): void
    {
        $filter = new class extends Filter {
            // phpcs:ignore Magento2.Functions.StaticFunction
            public function __construct()
            {
            }

            /**
             * @return array{string, string}
             */
            public function read(string $body): array
            {
                [$directive, $modifiers] = $this->explodeModifiers($body, 'escape');

                return [$this->getTransParameters($directive)[0], $modifiers];
            }
        };

        self::assertSame(1, preg_match(Template::CONSTRUCTION_PATTERN, $edited, $construction));
        self::assertSame($edited, $construction[0]);
        self::assertSame('trans', $construction[1]);

        [$text, $modifiers] = $filter->read($construction[2]);
        self::assertSame($isHtml ? 'raw' : 'escape', $modifiers);

        $printed = $isHtml ? $text : (new Escaper())->escapeHtml($text);
        self::assertSame($typed, html_entity_decode($printed, ENT_QUOTES | ENT_HTML5));
    }
}
