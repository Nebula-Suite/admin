<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Customer;

use PHPUnit\Framework\TestCase;

/**
 * The shipped template, read as text.
 *
 * WHY THIS EXISTS
 *
 * The first version of this template nested one `{{depend}}` inside another.
 * `CONSTRUCTION_DEPEND_PATTERN` is non-greedy, so the outer directive closed on
 * the inner one's `{{/depend}}` and the leftover closing tag reached
 * `SimpleDirective`, whose regular expression needs `{{` followed by a letter.
 * It matched nothing, the processor read a group that had not participated, and
 * the customer received an email whose entire body was
 * `Error filtering template: Undefined array key "directiveName"`.
 *
 * Nothing else would have caught it. The template is valid HTML, phpcs and
 * phpstan never open it, and the send itself succeeds: the transport delivers
 * the error text as the message. It is only visible by reading the mail, which
 * is exactly the kind of failure this estate keeps producing.
 */
class PasswordSetEmailTemplateTest extends TestCase
{
    private function template(): string
    {
        $path = __DIR__ . '/../../../../view/frontend/email/customer_password_set_by_admin.html';

        self::assertFileExists($path, 'The template registered in email_templates.xml must exist.');

        return (string) file_get_contents($path);
    }

    /**
     * One level only. Two is not a style preference, it is broken output.
     */
    public function testNoDependIsNestedInsideAnother(): void
    {
        $depth = 0;
        $deepest = 0;

        preg_match_all('/\{\{(\/?)depend/', $this->template(), $matches, PREG_SET_ORDER);

        foreach ($matches as $match) {
            $depth += $match[1] === '/' ? -1 : 1;
            $deepest = max($deepest, $depth);
        }

        self::assertSame(0, $depth, 'Every {{depend}} must be closed exactly once.');
        self::assertLessThanOrEqual(
            1,
            $deepest,
            'A {{depend}} inside a {{depend}} closes on the wrong tag and the mail body '
            . 'becomes a filter error. Give the inner condition its own top-level depend.'
        );
    }

    /**
     * Every variable the template reads has to be one the notifier sets, or the
     * customer gets a gap where a sentence should be.
     */
    public function testEveryVariableItReadsIsOneTheNotifierSets(): void
    {
        // `this.` is the filter object itself, which core's own templates use to
        // build a store-scoped URL. Not a variable the notifier sets, and not one
        // it could set: it has to be resolved at render time, inside the store.
        preg_match_all('/\{\{(?:var|depend)\s+(?!this\.)([a-z_][a-z0-9_.]*)/i', $this->template(), $matches);

        $known = [
            'customer_name',
            'store_email',
            'store',
            'customer',
        ];

        foreach (array_unique($matches[1]) as $variable) {
            $root = explode('.', $variable)[0];

            self::assertContains(
                $root,
                $known,
                sprintf('The template reads {{...%s}}, which PasswordChangedNotifier does not set.', $variable)
            );
        }
    }

    /**
     * The subject line is what a worried customer reads first, and a template
     * with no `@subject` annotation silently sends with an empty one.
     */
    public function testItDeclaresASubject(): void
    {
        self::assertStringContainsString('@subject', $this->template());
    }

    /**
     * The advice moved to a card inside the account, where the customer arrives
     * already signed in. A link here competes with the one thing this mail is
     * asking them to do, which is sign in and replace a password somebody else
     * chose.
     */
    /**
     * People scan, so the lines a scanner must not miss are the emphasised ones:
     * what happened, what to do if it was not them, and what they will be asked
     * to do next.
     */
    public function testTheThreeThingsAScannerMustCatchAreEmphasised(): void
    {
        preg_match_all('/<strong>(.*?)<\/strong>/s', $this->template(), $matches);

        self::assertGreaterThanOrEqual(
            3,
            count($matches[1]),
            'A wall of even-weight paragraphs is a wall nobody reads.'
        );
    }

    public function testItSendsNobodyOffToConfigureAnything(): void
    {
        $template = $this->template();

        self::assertStringNotContainsString('passkey', strtolower($template));
        self::assertStringNotContainsString('account_totp', strtolower($template));
        self::assertStringNotContainsString('two-step', strtolower($template));
    }
}
