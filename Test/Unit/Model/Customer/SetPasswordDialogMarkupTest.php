<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Customer;

use PHPUnit\Framework\TestCase;

/**
 * The dialog's markup, read as text.
 *
 * WHY THIS EXISTS
 *
 * The plan for this feature has a trap numbered 8: the extension it replaces
 * puts the administrator's own password inside `customer_form`, where a password
 * manager fills it on page load and it is posted with every ordinary customer
 * save. The first version of this dialog carried a comment claiming the fields
 * lived outside that form. They did not.
 *
 * The panel is rendered by the form engine **inside** the element that posts to
 * `customer/index/save`, so the dialog is inside it too and cannot be moved
 * without moving the panel. Measured in a browser: both inputs enclosed by that
 * form.
 *
 * What actually keeps them out of the post is that neither has a `name`. An
 * input without one is never submitted and is far less interesting to a password
 * manager. Alpine reads the values through `x-model` and the controller reads its
 * own POST, so a name would buy nothing and leak on every save.
 *
 * Adding `name="..."` back is a one-word edit that looks like an improvement.
 * This test is what refuses it.
 */
class SetPasswordDialogMarkupTest extends TestCase
{
    private function template(): string
    {
        $path = __DIR__
            . '/../../../../view/adminhtml/templates/customer/snippet/password_actions.phtml';

        self::assertFileExists($path);

        return (string) file_get_contents($path);
    }

    /**
     * @return list<string>
     */
    private function credentialInputs(): array
    {
        preg_match_all('/<input\b[^>]*id="nebula-set-password-[a-z]+"[^>]*>/s', $this->template(), $matches);

        self::assertCount(2, $matches[0], 'The dialog should have exactly two credential inputs.');

        return $matches[0];
    }

    public function testNeitherCredentialInputCanBeSubmittedWithTheCustomerForm(): void
    {
        foreach ($this->credentialInputs() as $input) {
            self::assertStringNotContainsString(
                'name=',
                $input,
                'A named input inside the customer form is posted with every ordinary save.'
            );
        }
    }

    /**
     * Inside a form, Enter in a text field submits that form. Unbound, typing a
     * password and pressing Enter saved the customer instead of setting the
     * password, which is the same half-success the whole feature was built to
     * avoid.
     */
    public function testEnterSubmitsTheDialogRatherThanThePage(): void
    {
        foreach ($this->credentialInputs() as $input) {
            self::assertStringContainsString('@keydown.enter.prevent', $input);
        }
    }

    /**
     * Decision D6: one password field, no confirmation. A confirmation exists to
     * catch a typo in a value nobody can see, and this one has an eye.
     */
    public function testThereIsNoConfirmationField(): void
    {
        $template = $this->template();

        self::assertStringNotContainsString('password_confirmation', $template);
        self::assertStringNotContainsString('Confirm password', $template);
    }

    /**
     * The administrator's own secret is never read aloud, so it gets no reveal.
     * The customer's is, which is the whole reason the other one has one.
     */
    public function testOnlyTheCustomerPasswordCanBeRevealed(): void
    {
        $template = $this->template();

        self::assertSame(
            1,
            substr_count($template, 'toggleReveal()'),
            'Exactly one field should offer a reveal, and it is not the administrator\'s own.'
        );
    }
}
