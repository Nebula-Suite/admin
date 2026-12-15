<?php
/**
 * php-cs-fixer for this repository, owning .phtml indentation and nothing else.
 *
 * WHY THE CONFIG LIVES HERE
 *
 * The `cs-fixer` composer scripts pointed at `../.php-cs-fixer.dist.php`, the stock file Magento
 * ships in its own root. That path resolves only when this repository sits directly inside a
 * Magento root, which is not how it is checked out anywhere: in a bare clone the file is absent and
 * php-cs-fixer exits 16 with "Cannot read config file". The same manifest already declares the
 * Magento root three levels up for phpstan (`%currentWorkingDirectory%/../../..`), so the two
 * assumptions contradicted each other and the php-cs-fixer one was simply wrong.
 *
 * WHY THE FINDER DECLARES THE PATHS, AND THE SCRIPTS PASS NONE
 *
 * php-cs-fixer's ConfigurationResolver::resolveFinder() discards a config's Finder ENTIRELY the
 * moment a path is given on the command line, whenever that Finder declares `in()`. It replaces it
 * with `Finder::create()->in($yourPaths)`, which carries php-cs-fixer's default `*.php` and none of
 * the filtering written here. Nothing is reported: the rules still apply, so the run looks correct
 * while checking a different set of files than this file describes. A config whose Finder has no
 * `in()` is instead FULFILLED by the paths, which is why the stock Magento file appeared to work.
 *
 * So the selection lives here and the scripts pass no path. Read the two together or neither makes
 * sense.
 *
 * WHY .phtml ONLY
 *
 * The division of labour is already written down, in the shared ruleset this repository consumes:
 * PSR-12 was designed for pure .php, embedded PHP-in-HTML breaks its indentation rules because the
 * HTML container sets the visual scope, so `phpcs/nebula.xml` excludes three indentation sniffs and
 * says "php-cs-fixer owns .phtml indentation; phpcs PSR-12 still enforces semantics on .phtml".
 * This file is that sentence, executable.
 *
 * Measured 2026-09-19 on the 281 templates then in `code/` and `design/` (now all under `src/`): 62 disagree, 42 of them on
 * `statement_indentation`, which is precisely the rule phpcs stopped enforcing and handed here.
 *
 * Widening the same rules to .php as well was measured and NOT taken: 242 files, 180 of them .php,
 * dominated by `ordered_imports` across 101 files. That is a repository-wide rewrite and a second
 * decision, and .php indentation being enforced by nothing today is a real gap that belongs in its
 * own change rather than inside a fix to a broken path.
 *
 * The rules are the set these scripts nominally ran under, restated rather than copied.
 */

$finder = PhpCsFixer\Finder::create()
    ->in([__DIR__ . '/src'])
    // `name()` is additive against PhpCsFixer\Finder's built-in `*.php`, and Symfony's Finder ORs
    // its name filters, so restricting to templates takes a `notName` rather than a `name` alone.
    ->name('*.phtml')
    ->notName('*.php')
    ->exclude(['node_modules', 'vendor', 'Test', 'tests']);

$config = new PhpCsFixer\Config();

return $config->setFinder($finder)
    ->setRules([
        '@PSR2' => true,
        'array_syntax' => ['syntax' => 'short'],
        'concat_space' => ['spacing' => 'one'],
        'include' => true,
        'new_with_braces' => true,
        'no_empty_statement' => true,
        'no_extra_blank_lines' => true,
        'no_leading_import_slash' => true,
        'no_leading_namespace_whitespace' => true,
        'no_multiline_whitespace_around_double_arrow' => true,
        'multiline_whitespace_before_semicolons' => true,
        'no_singleline_whitespace_before_semicolons' => true,
        'no_trailing_comma_in_singleline_array' => true,
        'no_unused_imports' => true,
        'no_whitespace_in_blank_line' => true,
        'object_operator_without_whitespace' => true,
        'ordered_imports' => true,
        'standardize_not_equals' => true,
        'ternary_operator_spaces' => true,
    ]);
