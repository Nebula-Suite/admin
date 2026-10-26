<?php

declare(strict_types=1);

namespace Nebula\Form\Test\Unit\View;

use PHPUnit\Framework\TestCase;

/**
 * The form shell's <form> must carry `novalidate`.
 *
 * Nebula's own validator (`data-validate`, `window.Nebula.validateForm`) owns
 * validation and shows its own messages. Left to the browser, a native
 * `required` on a field inside a collapsed fieldset or an inactive tab blocks
 * `requestSubmit()` silently — after the "Saving…" overlay is already up — and
 * the page hangs with nothing to click. A template attribute is the kind of
 * thing a refactor drops without noticing, so it is pinned.
 */
class FormShellNovalidateTest extends TestCase
{
    public function testTheShellFormOptsOutOfBrowserValidation(): void
    {
        $template = dirname(__DIR__, 3) . '/view/adminhtml/templates/form-shell.phtml';
        $source = (string) file_get_contents($template);

        // The docblock at the top of the template mentions "<form>" in prose, and the real tag's
        // attributes contain closing PHP tags from the escaper calls, so "up to the first >" is
        // the wrong boundary. The tag ends where its first hidden input begins. (And a closing
        // PHP tag must not be spelled out in this comment either: it would end PHP mode here.)
        self::assertSame(
            1,
            preg_match('/<form\s+x-ref=(.*?)<input type="hidden" name="form_key"/s', $source, $match),
            'form-shell.phtml renders one <form x-ref=…> followed by the form_key input.'
        );
        self::assertMatchesRegularExpression(
            '/\snovalidate(\s|$)/',
            $match[1],
            'The shell <form> lost its novalidate attribute; see the comment above it in form-shell.phtml.'
        );
    }
}
