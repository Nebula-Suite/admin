<?php

declare(strict_types=1);

namespace Nebula\Component\Console\Command;

use Magento\Framework\App\Area;
use Magento\Framework\App\AreaList;
use Magento\Framework\App\State;
use Magento\Framework\Filesystem\Driver\File as FileDriver;
use Magento\Framework\Module\Dir\Reader as DirReader;
use Magento\Framework\Module\ModuleListInterface;
use Magento\Framework\ObjectManagerInterface;
use Nebula\Component\Api\V1\FilterOptionSourceRegistryInterface;
use Nebula\Component\Api\V1\OptionSourceRegistryInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Checks that every option source a definition names can actually answer.
 *
 * Why this exists. `nebula:lint` proves a definition matches its schema, which
 * says `optionsSource` is a string — not that the alias is registered, and not
 * that `optionsMethod` names a method the resolved class has. Both are silent
 * when wrong: `OptionSourceResolver::toOptionArray()` catches everything and
 * returns `[]`, so a missing alias, a method that does not exist and a shape it
 * cannot read all render as a select with no options. On a required field that
 * is a form which cannot be submitted, and the page looks completely normal.
 *
 * It was not hypothetical. The store forms named `getGroupValuesForForm`, which
 * has never existed on `System\Store`, and `getStoreValuesForForm`, which does
 * exist and returned a shape the resolver used to drop. Between them: an empty
 * required Store on the store view form (so no store view could be created at
 * all), an empty Default Store, an empty Default Store View, and the same empty
 * Store select on the search term and URL rewrite forms two pages away. Nobody
 * saw it for as long as those pages did not mount. See OPEN-WAVES D17.
 *
 * **What this deliberately does not check: whether the list comes back empty.**
 * Emptiness is a fact about data and request context, not about the definition.
 * `magento.bulk.description` is a DISTINCT over the *current admin's* bulk rows,
 * so it is correctly empty in a CLI run and correctly populated in the browser.
 * A check that flagged it would be wrong on the one case it fired on, and a
 * check that is wrong the first time it fires gets ignored the second time. So
 * this asserts only what a definition can be held to: the alias resolves, and
 * the method is there to call.
 */
class LintOptionSourcesCommand extends Command
{
    /**
     * Definition directories to scan, and the source/method key pairs that can
     * appear anywhere inside them. Form fields use `optionsSource`; grid column
     * filters use `filterOptionsSource`; both nest arbitrarily deep (fieldsets,
     * layout trees, tabs), so the walk is recursive rather than path-aware.
     *
     * @var array<int, array{0: string, 1: string}>
     */
    private const SOURCE_KEYS = [
        ['optionsSource', 'optionsMethod'],
        ['filterOptionsSource', 'filterOptionsMethod'],
    ];

    /** @var array<int, string> */
    private const DEFINITION_DIRS = ['grid', 'form', 'snippet', 'component'];

    private ?OptionSourceRegistryInterface $optionSourceRegistry = null;

    private ?FilterOptionSourceRegistryInterface $filterOptionSourceRegistry = null;

    /**
     * The two registries are resolved in {@see execute()} rather than injected,
     * and that is load-bearing rather than sloppy. Bindings belong in a global
     * `etc/di.xml`, but an `etc/adminhtml/di.xml` anywhere in the install
     * REPLACES that whole argument for the admin area, so the set an admin
     * request sees is not the set the global config holds. An instance built
     * before the adminhtml config is loaded would be checked against bindings
     * no admin page ever uses — which is how a Pro module silently replaced 26
     * aliases with two and took 33 admin screens down. Console commands are
     * constructed during command registration, in the global area, so
     * constructor injection would hand us exactly that wrong instance.
     * ({@see DoctorCommand} takes a Proxy for a neighbouring reason.)
     */
    public function __construct(
        private readonly DirReader $dirReader,
        private readonly FileDriver $fileDriver,
        private readonly ModuleListInterface $moduleList,
        private readonly ObjectManagerInterface $objectManager,
        private readonly AreaList $areaList,
        private readonly State $appState,
        ?string $name = null,
    ) {
        parent::__construct($name);
    }

    protected function configure(): void
    {
        $this->setName('nebula:lint:options')
            ->setDescription(
                'Check that every optionsSource / filterOptionsSource in every '
                . 'definition resolves, and that its optionsMethod exists.'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->enterAdminhtml();

        $usages = [];
        foreach ($this->collectDefinitions() as $file) {
            $definition = json_decode((string) @file_get_contents($file), true);
            if (!is_array($definition)) {
                continue;
            }
            $this->walk($definition, $file, '', $usages);
        }

        if ($usages === []) {
            $output->writeln('<comment>No option sources found in any definition.</comment>');
            return Command::SUCCESS;
        }

        $problems = [];
        foreach ($usages as $usage) {
            $problem = $this->check($usage);
            if ($problem !== null) {
                $problems[] = $problem;
            }
        }

        $files = count(array_unique(array_column($usages, 'file')));

        foreach ($problems as $problem) {
            $output->writeln('<comment>' . $problem['file'] . '</comment>');
            $output->writeln(sprintf(
                '  <fg=red>%s: %s</> <fg=gray>(%s="%s"%s)</>',
                $problem['field'],
                $problem['why'],
                $problem['kind'],
                $problem['alias'],
                $problem['method'] === null ? '' : ', method="' . $problem['method'] . '"'
            ));
        }

        if ($problems !== []) {
            $output->writeln('');
            $output->writeln(sprintf(
                '<error>%d of %d option source(s) cannot answer.</error>',
                count($problems),
                count($usages)
            ));

            return Command::FAILURE;
        }

        $output->writeln(sprintf(
            '<info>All %d option sources across %d definitions resolve.</info>',
            count($usages),
            $files
        ));

        return Command::SUCCESS;
    }

    /**
     * Load the adminhtml area's DI config, then resolve the registries from it.
     * Definitions are adminhtml artifacts and their aliases are bound in
     * adminhtml di.xml; checking them from the global area would report every
     * one of them missing.
     */
    private function enterAdminhtml(): void
    {
        try {
            $this->appState->setAreaCode(Area::AREA_ADMINHTML);
        } catch (\Throwable) {
            // Already set — Symfony's own bootstrap may have done it.
        }

        $this->areaList->getArea(Area::AREA_ADMINHTML)->load(Area::PART_CONFIG);

        $this->optionSourceRegistry = $this->objectManager->get(OptionSourceRegistryInterface::class);
        $this->filterOptionSourceRegistry = $this->objectManager->get(FilterOptionSourceRegistryInterface::class);
    }

    /**
     * @param array{file: string, field: string, kind: string, alias: string, method: string|null, hasSource: bool} $usage
     * @return array<string, mixed>|null
     */
    private function check(array $usage): ?array
    {
        // A method named with no source is not a broken source, it is a line
        // that does nothing — the resolver never looks at it. Silent, and the
        // author plainly meant something by writing it.
        if (!$usage['hasSource']) {
            return $usage + ['why' => 'names a method but no source, so it is ignored entirely'];
        }

        $alias = $usage['alias'];
        $wantsFilterRegistry = $this->readsThroughFilterRegistry($usage);

        $wanted = $wantsFilterRegistry ? $this->filterOptionSourceRegistry : $this->optionSourceRegistry;
        $other = $wantsFilterRegistry ? $this->optionSourceRegistry : $this->filterOptionSourceRegistry;

        try {
            if ($wanted->has($alias)) {
                $source = $wanted->get($alias);
            } elseif ($other->has($alias)) {
                // Registered, and in the registry this position does not read. The select
                // renders empty and nothing errors, which is the failure #291's filter half
                // was: three grids named nebula.store.view as a filterOptionsSource while only
                // the option registry bound it. Accepting either registry, as this check used
                // to, cannot see that at all.
                return $usage + [
                    'why' => sprintf(
                        'alias is registered in the %s registry, but this position resolves through the %s one',
                        $wantsFilterRegistry ? 'option source' : 'filter option source',
                        $wantsFilterRegistry ? 'filter option source' : 'option source'
                    ),
                ];
            } else {
                return $usage + ['why' => 'alias is not registered in either option source registry'];
            }
        } catch (\Throwable $e) {
            return $usage + ['why' => 'alias could not be instantiated: ' . $e->getMessage()];
        }

        $method = $usage['method'] ?? 'toOptionArray';

        if (!method_exists($source, $method)) {
            return $usage + [
                'why' => sprintf('%s has no %s()', get_class($source), $method),
            ];
        }

        return null;
    }

    /**
     * Which registry the RUNTIME resolves this usage through, which is not always the one the
     * key name suggests.
     *
     * A grid column filter reads {@see \Nebula\Component\Model\OptionSourceResolver::toLabelMap()},
     * and so does a mass action's `additional` select: {@see \Nebula\Grid\Model\MassActionLoader}
     * calls the same method. `toLabelMap()` resolves through the FILTER registry, so a mass
     * action's `optionsSource` must be bound there however much the key name reads like a form
     * field's. `magento.review.status` is registered in both registries, which is why nothing has
     * ever noticed.
     *
     * @param array{field: string, kind: string} $usage
     */
    private function readsThroughFilterRegistry(array $usage): bool
    {
        if ($usage['kind'] === 'filterOptionsSource') {
            return true;
        }

        return str_contains('/' . $usage['field'], '/massActions/');
    }

    /**
     * @param array<mixed> $node
     * @param array<int, array<string, mixed>> $usages
     */
    private function walk(array $node, string $file, string $path, array &$usages): void
    {
        foreach ($node as $key => $value) {
            if (!is_array($value)) {
                continue;
            }

            foreach (self::SOURCE_KEYS as [$sourceKey, $methodKey]) {
                $hasSource = isset($value[$sourceKey]) && is_string($value[$sourceKey]);
                $hasMethod = isset($value[$methodKey]) && is_string($value[$methodKey]);

                if (!$hasSource && !$hasMethod) {
                    continue;
                }

                $usages[] = [
                    'file' => $file,
                    'field' => ltrim($path . '/' . $key, '/'),
                    'kind' => $sourceKey,
                    'alias' => $hasSource ? (string) $value[$sourceKey] : '',
                    'method' => $hasMethod ? (string) $value[$methodKey] : null,
                    'hasSource' => $hasSource,
                ];
            }

            $this->walk($value, $file, $path . '/' . $key, $usages);
        }
    }

    /**
     * @return array<int, string>
     */
    private function collectDefinitions(): array
    {
        $files = [];

        foreach ($this->moduleList->getNames() as $moduleName) {
            try {
                $moduleDir = $this->dirReader->getModuleDir('', $moduleName);
            } catch (\Throwable) {
                continue;
            }

            foreach (self::DEFINITION_DIRS as $kind) {
                $dir = $moduleDir . '/view/adminhtml/' . $kind;

                try {
                    if (!$this->fileDriver->isExists($dir)) {
                        continue;
                    }
                    $entries = $this->fileDriver->readDirectory($dir);
                } catch (\Throwable) {
                    continue;
                }

                foreach ($entries as $entry) {
                    if (str_ends_with($entry, '.json')) {
                        $files[$entry] = $entry;
                    }
                }
            }
        }

        return array_values($files);
    }
}
