<?php

declare(strict_types=1);

/**
 * Exercise every registered selection source against the real database and print what comes back.
 *
 * WHY THIS EXISTS. A selection source composes a query, and neither phpcs nor phpstan can see
 * whether the schema can answer it: a column name is just a string, and a well-typed call to a
 * column that does not exist is well-typed. On 2026-09-14 `CartPriceRuleSource` filtered on
 * `salesrule.code`, which Magento 2 does not have, and both checkers passed it.
 *
 * WHAT MAKES THAT WORTH A SCRIPT. The palette absorbs a failing source on purpose — the group comes
 * back empty so one broken entity cannot take the launcher down with it. The cost is that a source
 * throwing on every query looks exactly like a source that matched nothing, on screen and in the
 * console. Running the query and looking at the rows is the only thing that tells them apart.
 *
 * Usage, from anywhere:
 *
 *     php tests/playwright/fixtures/probe-selection-sources.php
 *     php tests/playwright/fixtures/probe-selection-sources.php "veronica" "H20"
 *
 * It is READ ONLY: collection reads, no writes, no config, no theme, no browser. So it needs no
 * store lock and can be run while another lane holds one.
 *
 * It resolves sources from THIS checkout, not from the installed one. The install's
 * `vendor/qoliber/*` symlinks point at whichever checkout is currently served, so without the
 * prepended autoloader a worktree would silently probe somebody else's tree and report their
 * results as yours.
 */

require (require __DIR__ . '/magento-root.php');

use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\State;
use Nebula\Component\Api\V1\SelectionSourceInterface;

$checkout = dirname(__DIR__, 3);

// Namespace prefix => package directory under src/.
$packageDirs = [
    'Nebula\\Theme\\' => 'module-nebula-theme',
    'Nebula\\Grid\\' => 'module-nebula-grid',
    'Nebula\\LandingPage\\' => 'module-nebula-landing-page',
    'Nebula\\Core\\' => 'module-nebula',
];

spl_autoload_register(static function (string $class) use ($checkout, $packageDirs): void {
    foreach ($packageDirs as $prefix => $packageDir) {
        if (!str_starts_with($class, $prefix)) {
            continue;
        }
        $file = $checkout . '/src/' . $packageDir . '/'
            . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
            return;
        }
    }
}, true, true);

$bootstrap = Bootstrap::create(BP, $_SERVER);
$om = $bootstrap->getObjectManager();
$om->get(State::class)->setAreaCode('adminhtml');

// Say which tree is being measured before printing a single result. A probe that quietly reads the
// other checkout produces entirely plausible output about code nobody changed.
$probe = new ReflectionClass(SelectionSourceInterface::class);
printf("checkout under test: %s\n", $checkout);
printf("interface resolved from: %s\n\n", dirname($probe->getFileName()));

$queries = array_slice($argv, 1);
if ($queries === []) {
    // Deliberately generic: a term that should hit something on most installs, one that should hit
    // nothing, and a two-word term, because multi-term AND is the rule every source implements
    // separately and therefore the one most likely to differ between them.
    $queries = ['a', 'zzqqzz', 'not a real thing'];
}

/**
 * Sources are discovered by SCANNING THIS CHECKOUT, not by reading the registry.
 *
 * The registry is built from merged DI, which Magento reads through the install's
 * `vendor/qoliber/*` symlinks — so in a worktree it lists whatever tree is currently served and
 * knows nothing about a source added here. Scanning the files answers the question actually being
 * asked: does the code in front of me compose a query this database can answer.
 *
 * The registry is still consulted, for the alias, because an alias is how a source is reached and a
 * source with no alias is unreachable however well its query runs.
 *
 * @return array<string, class-string>
 */
$discover = static function (string $checkout): array {
    $found = [];
    foreach (glob($checkout . '/src/*/Model/Selection/*.php') ?: [] as $file) {
        // src/<package-dir> is named after the mirror, not the module, so read the namespace.
        if (!preg_match('/^namespace\s+([^;]+);/m', (string) file_get_contents($file), $match)) {
            continue;
        }
        $class = $match[1] . '\\' . basename($file, '.php');
        if (!class_exists($class)) {
            continue;
        }
        $reflection = new ReflectionClass($class);
        if ($reflection->isAbstract() || !$reflection->implementsInterface(SelectionSourceInterface::class)) {
            continue;
        }
        $found[$class] = $class;
    }

    return $found;
};

/** @var \Nebula\Component\Model\Selection\SelectionSourceRegistry $registry */
$registry = $om->get(\Nebula\Component\Model\Selection\SelectionSourceRegistry::class);
$reflection = new ReflectionClass($registry);
$property = $reflection->getProperty('sources');
/** @var array<string, SelectionSourceInterface> $registered */
$registered = $property->getValue($registry);

$aliasOf = [];
foreach ($registered as $alias => $instance) {
    $aliasOf[get_class($instance)] = $alias;
}

$classes = $discover($checkout);
if ($classes === []) {
    fwrite(STDERR, "No selection sources found under {$checkout}/src/*/Model/Selection/.\n");
    exit(1);
}

$failed = 0;

foreach ($classes as $class) {
    try {
        /** @var SelectionSourceInterface $source */
        $source = $om->create($class);
    } catch (\Throwable $e) {
        $failed++;
        printf("%-34s CONSTRUCT FAILED: %s\n\n", basename(str_replace('\\', '/', $class)), $e->getMessage());
        continue;
    }

    // An interceptor subclass is still the same source; strip it before looking up the alias.
    $alias = $aliasOf[$class] ?? $aliasOf[get_parent_class($source) ?: ''] ?? '(not registered here)';

    printf("%-34s alias=%-22s acl=%s\n", basename(str_replace('\\', '/', $class)), $alias, $source->getAclResource());

    foreach ($queries as $query) {
        try {
            $rows = $source->search($query, 1, 5, []);
        } catch (\Throwable $e) {
            $failed++;
            printf("   %-22s THREW %s: %s\n", '"' . $query . '"', get_class($e), substr($e->getMessage(), 0, 110));
            continue;
        }

        printf("   %-22s %d row(s)\n", '"' . $query . '"', count($rows));

        foreach ($rows as $row) {
            $label = $row['label'] ?? $row['name'] ?? $row['title'] ?? null;
            printf(
                "        %-38s | %-40s | %s\n",
                $label ?? '!! no label/name/title key',
                (string) ($row['meta'] ?? ''),
                isset($row['url']) ? 'url' : '!! no url, will not appear in the palette'
            );
        }
    }
    echo "\n";
}

if ($failed > 0) {
    fwrite(STDERR, sprintf("%d query/queries threw. A source that throws shows as an empty group in the palette.\n", $failed));
    exit(1);
}

echo "No source threw.\n";
