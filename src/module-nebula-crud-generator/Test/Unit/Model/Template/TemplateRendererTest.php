<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Test\Unit\Model\Template;

use PHPUnit\Framework\TestCase;
use Nebula\CrudGenerator\Model\Template\TemplateRenderer;

class TemplateRendererTest extends TestCase
{
    private TemplateRenderer $renderer;

    protected function setUp(): void
    {
        $this->renderer = new TemplateRenderer();
    }

    public function testSubstitutesScalars(): void
    {
        self::assertSame('Hello Post', $this->renderer->render('Hello {{entity}}', ['entity' => 'Post']));
    }

    public function testUnknownVariableIsEmpty(): void
    {
        self::assertSame('X', $this->renderer->render('X{{missing}}', []));
    }

    public function testEachBlock(): void
    {
        $out = $this->renderer->render(
            "start\n{{#each cols}}- {{name}}: {{type}}\n{{/each}}end",
            ['cols' => [['name' => 'a', 'type' => 'int'], ['name' => 'b', 'type' => 'string']]]
        );
        self::assertSame("start\n- a: int\n- b: string\nend", $out);
    }

    public function testIfBlock(): void
    {
        $tpl = '{{#if on}}YES{{/if}}{{#if off}}NO{{/if}}';
        self::assertSame('YES', $this->renderer->render($tpl, ['on' => true, 'off' => false]));
    }
}
