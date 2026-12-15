<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit\Model\Diagnostics;

use Nebula\Component\Model\Diagnostics\InertNoticePreference;
use PHPUnit\Framework\TestCase;

/**
 * The console half of the dead-require diagnostic must not be switchable (#325).
 *
 * The pill is a per-administrator choice. The console warning is the witness for
 * a call that was swallowed to keep the page alive, and a witness an operator can
 * turn off is not a witness — that is the whole reason the shims stopped being
 * silent. Nothing in a unit test can prove what a browser logs, so this asserts
 * the one thing that is checkable and that a future edit would have to break
 * first: the preference does not reach the shim that does the warning.
 *
 * The browser arm is `admin-legacy-require-sweep.spec.ts`, which reads the
 * warnings themselves off real admin pages and ratchets their count.
 */
class InertConsoleChannelIsUnconditionalTest extends TestCase
{
    private const ROOT_TEMPLATE = __DIR__
        . '/../../../../../../../design/adminhtml/Nebula/backend/Magento_Theme/templates/root.phtml';

    private function rootTemplate(): string
    {
        $path = realpath(self::ROOT_TEMPLATE);
        self::assertNotFalse($path, 'root.phtml not found at ' . self::ROOT_TEMPLATE);

        return (string) file_get_contents($path);
    }

    /** The inline script the shims are emitted from. */
    private function shimScript(): string
    {
        $template = $this->rootTemplate();

        $start = strpos($template, 'var nebulaCaller');
        $end = strpos($template, '$requireShimScript = ob_get_clean()');
        self::assertIsInt($start, 'The require shim no longer starts where this test looks');
        self::assertIsInt($end, 'The require shim no longer ends where this test looks');

        return substr($template, $start, $end - $start);
    }

    public function testTheShimStillWarnsOnEveryDeadRequire(): void
    {
        $shim = $this->shimScript();

        self::assertStringContainsString('[Nebula] [dead-require]', $shim);
        self::assertStringContainsString('console.warn', $shim);
    }

    public function testThePillPreferenceDoesNotReachTheConsoleShim(): void
    {
        // Case-insensitive, and the PHP variable as well as the JS property. The
        // first version of this test matched 'inertNotice' exactly, so a shim
        // gated on `nebulaInertNoticeFlag` sailed through it — the check could
        // not fail, which is the one thing a witness must be able to do.
        $shim = $this->shimScript();

        foreach (['inertnotice', '$nebulainertnotice'] as $needle) {
            self::assertFalse(
                str_contains(strtolower($shim), $needle),
                'The console warnings must not consult the pill preference (found "' . $needle
                . '"): a diagnostic an operator can switch off cannot be the witness for a '
                . 'swallowed call.'
            );
        }
    }

    /**
     * The property, not one spelling of it.
     *
     * The test above asks whether the shim mentions the pill preference. That is
     * a weaker question than the one that matters: a warning gated on ANY flag is
     * a conditional witness, and `nebulaDeveloperMode` would sail straight through
     * a name check. Quality caught this one level above the case-sensitivity bug
     * already fixed here, and it is the same shape: asserting against a spelling
     * rather than against the behaviour.
     *
     * So this reads the path a call actually takes — from the shim's entry to its
     * `console.warn` — and allows exactly one early return, the documented
     * `require.config({})` guard, which is a different call shape rather than a
     * switch. Anything else that can skip the warning fails here.
     *
     * Scope: `require()` and `define()`, the two shims whose warnings are
     * unconditional today. The three stubs built by the `nebulaInert` factory
     * return early on `nebulaDeveloperMode`, so in production they witness
     * nothing. That is pre-existing and deliberate-looking, and whether every
     * swallowed call deserves a production witness is an owner decision, not a
     * thing to change under a test fix. This test does not cover them, and says
     * so rather than quietly passing them.
     */
    public function testNoFlagCanSkipTheWarningOnTheAlwaysOnShims(): void
    {
        $shim = $this->shimScript();

        foreach (['window.require = function', 'window.define = function'] as $entry) {
            $start = strpos($shim, $entry);
            self::assertIsInt($start, 'The ' . $entry . ' shim moved; this test no longer reads it');

            $warn = strpos($shim, 'console.warn', $start);
            self::assertIsInt($warn, 'No console.warn follows ' . $entry . ': the witness is gone');

            $prologue = substr($shim, $start, $warn - $start);

            // The one legitimate early exit: require.config({}) is a different
            // call shape, not a switch on whether to report.
            $prologue = str_replace(
                "if (typeof deps === 'object' && !Array.isArray(deps)) return;",
                '',
                $prologue
            );

            self::assertFalse(
                str_contains($prologue, 'return'),
                'An early return can skip the ' . $entry . ' warning, so the witness is conditional. '
                . 'The console channel must report every swallowed call regardless of mode, user or '
                . 'preference. Prologue was: ' . trim($prologue)
            );
        }
    }

    /**
     * Pins the gap the test above deliberately does not cover, so it cannot move
     * without somebody noticing.
     *
     * `nebulaInert` builds the `toggleValueElements()`, `fireEvent()` and
     * `Fieldset.*` stubs, and its first line returns when the install is not in
     * developer mode. So on a production install three of the five swallowed
     * call shapes write no console line and record nothing: they have no witness
     * at all, which sits awkwardly beside the claim that the console channel is
     * the unswitchable one.
     *
     * This is pre-existing and reads as deliberate — the original comment argues
     * a merchant cannot act on any of it. Whether that is still the right trade
     * is an owner decision and is on the board, so this test does not change the
     * behaviour. It records it. If the factory gate is lifted, or quietly
     * extended to another shim, this fails and the decision gets made on purpose.
     */
    public function testTheInertFactoryIsStillDeveloperModeOnlyAndThatIsAKnownGap(): void
    {
        $shim = $this->shimScript();

        $factory = strpos($shim, 'var nebulaInert = function');
        self::assertIsInt($factory, 'The nebulaInert factory moved; re-check what it gates');

        $warn = strpos($shim, 'console.warn', $factory);
        self::assertIsInt($warn);

        self::assertStringContainsString(
            'if (!nebulaDeveloperMode) return;',
            substr($shim, $factory, $warn - $factory),
            'The nebulaInert stubs are expected to be developer-mode only today. If this changed, '
            . 'the owner decision on whether every swallowed call needs a production witness has '
            . 'been made somewhere — update this test and the dead-require-diagnostic doc together.'
        );
    }

    public function testThePreferenceIsStillEmittedForThePill(): void
    {
        // The negative above would also pass if the flag were deleted outright,
        // which would silently take the pill option with it.
        $template = $this->rootTemplate();

        self::assertStringContainsString('window.Nebula.inertNotice', $template);
        self::assertStringContainsString('isInertNoticeVisible()', $template);
    }

    public function testTheExtraKeyIsNamespacedLikeTheOtherPerUserPreferences(): void
    {
        // admin_user.extra is shared with menu and config pinning; an unprefixed
        // key here would be a collision waiting to happen.
        self::assertStringStartsWith('nebula', InertNoticePreference::EXTRA_KEY);
    }
}
