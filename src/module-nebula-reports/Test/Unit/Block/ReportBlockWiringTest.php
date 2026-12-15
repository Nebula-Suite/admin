<?php

declare(strict_types=1);

namespace Nebula\Reports\Test\Unit\Block;

use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Twelve report blocks, one shape, and three strings each that nothing checks.
 *
 * Every block here is a drop-in replacement for a stock Magento report container: it keeps the
 * parent so the controller's `getBlock()` and `_initReportAction()` still resolve, and overrides
 * `_toHtml()` to emit a Nebula grid and a filter bar instead of the stock table. That design is
 * sound and it leaves three references held only as string constants:
 *
 *   NEBULA_GRID_ID    the grid definition to render
 *   FILTER_TEMPLATE   the filter bar's template
 *   the parent class  the reason the stock controller keeps working
 *
 * NONE OF THE THREE FAILS LOUDLY.
 *
 * A grid id naming no definition renders an empty grid — the page loads, the filter bar is there,
 * the table is blank, and it is indistinguishable from a report with no data. On a REPORT that is
 * the worst possible failure mode, because "no sales in this period" is a legitimate answer and a
 * merchant has no way to tell the difference.
 *
 * A missing template throws at render, which is at least loud, but only on the one page.
 *
 * And a parent class swapped for the wrong one breaks `_initReportAction()` silently: the
 * controller asks the layout for blocks that are no longer created, and the date filter stops being
 * applied while the page still renders a full report.
 *
 * WHY THIS IS ONE STRUCTURAL TEST AND NOT TWELVE UNIT TESTS
 *
 * Rendering `_toHtml()` needs a layout that can build a Nebula grid, which needs a booted
 * application; a mocked layout would only assert that the block calls the methods this test already
 * reads out of the source. What is actually fragile is the wiring, and the wiring is checkable
 * exactly as written. This also means a THIRTEENTH report block is covered the moment it is added,
 * rather than when someone remembers to write its test.
 */
class ReportBlockWiringTest extends TestCase
{
    private const BLOCK_DIR = __DIR__ . '/../../../Block/Adminhtml';
    private const MODULE_DIR = __DIR__ . '/../../..';

    /**
     * @return list<array{0: string, 1: string}> [class, relative source path]
     */
    public static function reportBlocks(): array
    {
        $blocks = [];
        $base = realpath(self::BLOCK_DIR);
        self::assertNotFalse($base, 'Block/Adminhtml is missing.');

        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $relative = substr($file->getPathname(), strlen($base) + 1);
            $class = 'Nebula\\Reports\\Block\\Adminhtml\\'
                . str_replace(['/', '.php'], ['\\', ''], $relative);
            $blocks[$relative] = [$class, $file->getPathname()];
        }

        ksort($blocks);

        self::assertNotEmpty($blocks, 'No report blocks found — the discovery is broken, not the code.');

        return $blocks;
    }

    /**
     * The whole point of the subclass: keep the stock block as the parent so the stock controller
     * keeps resolving its children.
     */
    public function testEveryReportBlockStillExtendsTheMagentoBlockItReplaces(): void
    {
        foreach (self::reportBlocks() as $relative => [$class]) {
            $parent = (new ReflectionClass($class))->getParentClass();

            self::assertNotFalse($parent, sprintf('%s has no parent at all.', $relative));
            self::assertStringStartsWith(
                'Magento\\Reports\\Block\\Adminhtml\\',
                $parent->getName(),
                sprintf(
                    '%s extends %s. It has to extend the stock report block it replaces, or the '
                    . 'controller\'s _initReportAction() asks the layout for children that are '
                    . 'never created and the date filter silently stops applying.',
                    $relative,
                    $parent->getName()
                )
            );
        }
    }

    /**
     * The assertion that matters most. A grid id pointing at no definition is a blank table on a
     * report page, which reads as "no data for this period".
     */
    public function testEveryGridIdNamesADefinitionThatExists(): void
    {
        $definitions = self::MODULE_DIR . '/view/adminhtml/grid';

        foreach (self::reportBlocks() as $relative => [$class]) {
            $gridId = $this->constant($class, 'NEBULA_GRID_ID');
            if ($gridId === null) {
                continue;
            }

            self::assertFileExists(
                $definitions . '/' . $gridId . '.json',
                sprintf(
                    '%s renders grid "%s" and no such definition ships. The page loads, the filter '
                    . 'bar renders and the table is empty — on a report, that is indistinguishable '
                    . 'from having no data.',
                    $relative,
                    $gridId
                )
            );
        }
    }

    public function testEveryFilterTemplateNamedByABlockShips(): void
    {
        foreach (self::reportBlocks() as $relative => [$class]) {
            $template = $this->constant($class, 'FILTER_TEMPLATE');
            if ($template === null) {
                continue;
            }

            self::assertMatchesRegularExpression(
                '#^Nebula_\w+::#',
                $template,
                sprintf('%s names a template outside the Nebula modules: %s', $relative, $template)
            );

            [, $path] = explode('::', $template, 2);
            self::assertFileExists(
                self::MODULE_DIR . '/view/adminhtml/templates/' . $path,
                sprintf('%s renders %s, which does not ship.', $relative, $template)
            );
        }
    }

    /**
     * Every grid definition this module ships should be reachable. An orphan is not a bug in the
     * way a missing one is, but it is a page somebody built and nothing routes to — and the
     * cheapest moment to notice is now, not during the next audit.
     *
     * The report blocks cover twelve of them; the rest are claimed by layout XML, so this asserts
     * that each definition is named SOMEWHERE in the module rather than by a block specifically.
     */
    public function testNoGridDefinitionIsOrphaned(): void
    {
        $definitions = glob(self::MODULE_DIR . '/view/adminhtml/grid/*.json') ?: [];
        self::assertNotEmpty($definitions);

        $haystack = '';
        foreach (['Block', 'view/adminhtml/layout', 'etc'] as $dir) {
            $path = self::MODULE_DIR . '/' . $dir;
            if (!is_dir($path)) {
                continue;
            }
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path)) as $file) {
                if ($file->isFile()) {
                    $haystack .= (string) file_get_contents($file->getPathname());
                }
            }
        }

        foreach ($definitions as $definition) {
            $id = basename($definition, '.json');
            self::assertStringContainsString(
                $id,
                $haystack,
                sprintf(
                    'Grid definition "%s" is named by no block, layout or config in this module. '
                    . 'Either something routes to it from elsewhere and this test needs widening, '
                    . 'or it is a page nothing reaches.',
                    $id
                )
            );
        }
    }

    private function constant(string $class, string $name): ?string
    {
        $reflection = new ReflectionClass($class);

        return $reflection->hasConstant($name) ? (string) $reflection->getConstant($name) : null;
    }
}
