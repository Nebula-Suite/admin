<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Block;

use PHPUnit\Framework\TestCase;

/**
 * The Configure dialog's markup, shared by order create and the customer's cart tab.
 */
class ConfigureDialogTemplateTest extends TestCase
{
    private const TEMPLATE = __DIR__ . '/../../../view/adminhtml/templates/configure/dialog.phtml';

    /**
     * `x-model` sets a select's value before its `x-for` has drawn the options, so the value finds no option and the
     * select opens on "Choose an option"; a reconfigured cart line then showed blank choices.
     */
    public function testEveryDrawnOptionSelectsItselfFromTheSelectsModel(): void
    {
        $html = (string) file_get_contents(self::TEMPLATE);
        preg_match_all('/<select\b[^>]*x-model="([^"]+)"[^>]*>(.*?)<\/select>/s', $html, $selects, PREG_SET_ORDER);

        self::assertCount(2, $selects, 'the configurable attribute and the drop-down custom option');
        foreach ($selects as [, $model, $body]) {
            preg_match_all('/<option\b[^>]*:value=[^>]*>/s', $body, $options);
            self::assertNotEmpty($options[0], $model);
            foreach ($options[0] as $option) {
                self::assertStringContainsString(':selected="String(' . $model . ' ?? \'\')', $option, $model);
            }
        }
    }

    /**
     * On the customer edit page the dialog sits inside the customer form, which Enter in a field would submit once
     * that form has a default button, losing the cart edit.
     */
    public function testEnterIsHandledByTheDialog(): void
    {
        self::assertSame(1, preg_match('/<dialog\b[^>]*>/s', (string) file_get_contents(self::TEMPLATE), $dialog));
        self::assertStringContainsString('@keydown.enter="onEnter($event)"', $dialog[0]);
    }
}
