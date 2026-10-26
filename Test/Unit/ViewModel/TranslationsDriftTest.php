<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit\ViewModel;

use PHPUnit\Framework\TestCase;
use Nebula\Component\ViewModel\Translations;

/**
 * Keeps `t()` in the TypeScript and `__()` in the ViewModel from drifting apart.
 *
 * The two lists cannot be generated from each other: `i18n:collect-phrases`
 * scans PHP and PHTML and cannot see a `.ts` file, so a TS string is only
 * translatable because someone also wrote it as `__()` in Translations. When
 * they disagree, nothing breaks — the string simply stays English on every
 * locale, which is precisely the bug this whole mechanism exists to fix, and it
 * is invisible on an en_US install. So the guard reads the real `ts/` sources.
 *
 * Deliberately one-directional. A `t()` call with no entry is an error, because
 * that string is untranslatable. An unused entry is not: a string may be listed
 * ahead of the code that uses it, and stale entries cost a few bytes of an
 * object that is empty on English anyway.
 */
class TranslationsDriftTest extends TestCase
{
    /**
     * `pages/dashboard.ts` is excluded from the build; `i18n.ts` defines t()
     * rather than calling it, and its docblock shows example calls.
     */
    private const EXCLUDED = ['__tests__', 'pages/dashboard.ts', 'ts/i18n.ts'];

    public function testEveryTranslatedStringInTheBundlesIsListedForCollection(): void
    {
        $listed = (new Translations())->getSourceStrings();
        $used = $this->stringsPassedToT();

        self::assertNotEmpty($used, 'Found no t() calls at all — the scan is looking in the wrong place.');

        $missing = array_values(array_diff($used, $listed));

        self::assertSame([], $missing, sprintf(
            "These strings are passed to t() in ts/ but are not in Translations::phrases(), "
            . "so i18n:collect-phrases will never see them and they stay English:\n  - %s",
            implode("\n  - ", $missing)
        ));
    }

    public function testTheDictionaryDropsPhrasesThatTranslateToThemselves(): void
    {
        // With no translation installed every phrase is its own translation, so
        // an en_US page emits `{}` and the mechanism costs nothing.
        self::assertSame([], (new Translations())->getDictionary());
    }

    /**
     * @return array<int, string>
     */
    private function stringsPassedToT(): array
    {
        $found = [];

        foreach ($this->typeScriptFiles() as $file) {
            $source = (string) file_get_contents($file);

            // Single-quoted first argument only: every call site in the bundles
            // uses single quotes, and a template literal cannot be a lookup key
            // anyway because it is interpolated before t() sees it.
            preg_match_all("/(?<![\\w.$])t\\('((?:[^'\\\\]|\\\\.)*)'/", $source, $matches);

            foreach ($matches[1] as $raw) {
                $found[] = stripcslashes($raw);
            }

            // Both branches of a ternary key, t(cond ? 'a' : 'b').
            preg_match_all(
                "/(?<![\\w.$])t\\((?:[^'()?]|'(?:[^'\\\\]|\\\\.)*')*\\?\\s*'((?:[^'\\\\]|\\\\.)*)'\\s*:\\s*'((?:[^'\\\\]|\\\\.)*)'\\s*\\)/",
                $source,
                $ternaries
            );

            foreach (array_merge($ternaries[1], $ternaries[2]) as $raw) {
                $found[] = stripcslashes($raw);
            }
        }

        return array_values(array_unique($found));
    }

    /**
     * @return array<int, string>
     */
    private function typeScriptFiles(): array
    {
        $root = $this->themeTsRoot();
        $files = [];

        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root));
        foreach ($iterator as $entry) {
            /** @var \SplFileInfo $entry */
            if ($entry->getExtension() !== 'ts') {
                continue;
            }

            $path = str_replace('\\', '/', $entry->getPathname());
            foreach (self::EXCLUDED as $excluded) {
                if (str_contains($path, $excluded)) {
                    continue 2;
                }
            }

            $files[] = $path;
        }

        return $files;
    }

    /**
     * The theme's TS sources, found relative to this file rather than to the
     * install root: the package is symlinked in as a Composer path repository,
     * so counting dirname() levels from the autoloader lands outside it.
     *
     * A missing directory fails rather than skips. The theme ships in this same
     * package, so it cannot legitimately be absent — and a guard that quietly
     * skips is the same silence it was written to remove.
     */
    private function themeTsRoot(): string
    {
        $root = dirname(__DIR__, 6) . '/design/adminhtml/Nebula/backend/web/ts';

        self::assertDirectoryExists($root, 'Theme TypeScript sources are part of this package and must be readable.');

        return $root;
    }
}
