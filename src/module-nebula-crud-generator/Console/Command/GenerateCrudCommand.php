<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Console\Command;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Component\ComponentRegistrar;
use Nebula\CrudGenerator\Model\CrudGenerator;
use Nebula\CrudGenerator\Model\Generator\FormDefinitionBuilder;
use Nebula\CrudGenerator\Model\Generator\GeneratedFile;
use Nebula\CrudGenerator\Model\Generator\PhpFileGenerator;
use Nebula\CrudGenerator\Model\Mapping\GeneratorOptions;
use Nebula\CrudGenerator\Model\Output\FileWriter;
use Nebula\CrudGenerator\Model\Plan\CrudPlan;
use Nebula\CrudGenerator\Model\Plan\CrudPlanFactory;
use Nebula\CrudGenerator\Model\Schema\DbSchemaReader;
use Nebula\CrudGenerator\Model\Schema\TableResolution;
use Nebula\CrudGenerator\Model\Validation\ValidationPipeline;
use Nebula\CrudGenerator\Model\Validation\ValidationResult;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\HelperSet;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Process\Process;

class GenerateCrudCommand extends Command
{
    private const MODULE_PATTERN = '/^[A-Z][A-Za-z0-9]+_[A-Z][A-Za-z0-9]+$/';
    private const MODEL_PATTERN = '/^[A-Z][A-Za-z0-9]*$/';

    public function __construct(
        private readonly DbSchemaReader $dbSchemaReader,
        private readonly CrudPlanFactory $crudPlanFactory,
        private readonly CrudGenerator $crudGenerator,
        private readonly ValidationPipeline $validationPipeline,
        private readonly FormDefinitionBuilder $formDefinitionBuilder,
        private readonly FileWriter $fileWriter,
        private readonly DirectoryList $directoryList,
        private readonly ComponentRegistrar $componentRegistrar,
    ) {
        parent::__construct();

        // Standalone/test execution (no Symfony Application) has no helper
        // set by default, which makes getHelper('question') fatal. When the
        // command is registered on a real Application, setApplication()
        // replaces this with the Application's own helper set (which also
        // provides "question"), so this is purely a safe fallback.
        $this->setHelperSet(new HelperSet([new QuestionHelper()]));
    }

    protected function configure(): void
    {
        $this->setName('nebula:crud:generate')
            ->setDescription('Generate a full Nebula admin CRUD module from a database table')
            ->addArgument(
                'table',
                InputArgument::OPTIONAL,
                'Declared table name, e.g. qoliber_blog_post. Omit to enter interactive mode.'
            )
            ->addOption('module', null, InputOption::VALUE_REQUIRED, 'Target module, e.g. Vendor_Module')
            ->addOption('schema', null, InputOption::VALUE_REQUIRED, 'Explicit db_schema.xml path')
            ->addOption('entity', null, InputOption::VALUE_REQUIRED, 'Entity base name')
            ->addOption('label', null, InputOption::VALUE_REQUIRED, 'Human label column')
            ->addOption('exclude', null, InputOption::VALUE_REQUIRED, 'Columns to omit (comma separated)')
            ->addOption('hidden', null, InputOption::VALUE_REQUIRED, 'Columns rendered hidden')
            ->addOption('readonly', null, InputOption::VALUE_REQUIRED, 'Columns rendered read only')
            ->addOption('select', null, InputOption::VALUE_REQUIRED, 'Force select col:Source (repeatable, comma separated)')
            ->addOption('wysiwyg', null, InputOption::VALUE_REQUIRED, 'Force wysiwyg columns')
            ->addOption('searchable', null, InputOption::VALUE_REQUIRED, 'Grid searchable columns')
            ->addOption('grid-cols', null, InputOption::VALUE_REQUIRED, 'Grid column set')
            ->addOption('menu-parent', null, InputOption::VALUE_REQUIRED, 'Parent menu id')
            ->addOption('menu-title', null, InputOption::VALUE_REQUIRED, 'Menu label')
            ->addOption('sort-order', null, InputOption::VALUE_REQUIRED, 'Menu sort order')
            ->addOption('acl', null, InputOption::VALUE_REQUIRED, 'ACL resource id')
            ->addOption('route', null, InputOption::VALUE_REQUIRED, 'Admin route front name')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Run the pipeline, write nothing')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Overwrite existing files')
            ->addOption('compile', null, InputOption::VALUE_NONE, 'Run setup:di:compile after writing');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $resolution = null;

        $tableArgument = $input->getArgument('table');
        if (!is_string($tableArgument) || trim($tableArgument) === '') {
            if (!$input->isInteractive()) {
                $output->writeln('<error>The "table" argument is required. Pass it explicitly, e.g. '
                    . '`nebula:crud:generate qoliber_blog_post --module=Vendor_Module`, or run this command '
                    . 'in an interactive terminal to be prompted for the module and model instead.</error>');
                return Command::FAILURE;
            }

            $resolution = $this->runInteractivePrompts($input, $output);
            if ($resolution === null) {
                return Command::FAILURE;
            }
        }

        $moduleOption = $input->getOption('module');
        if (!is_string($moduleOption) || trim($moduleOption) === '') {
            $output->writeln('<error>--module is required, e.g. --module=Vendor_Module</error>');
            return Command::FAILURE;
        }

        $table = (string) $input->getArgument('table');

        if ($resolution === null) {
            try {
                $resolution = $this->resolveTable($input, $table);
            } catch (\InvalidArgumentException $e) {
                $output->writeln('<error>' . $e->getMessage() . '</error>');
                return Command::FAILURE;
            }
        }

        // The table's owning module never depends on itself: if the resolved
        // owner is the module we're generating (e.g. a second run adding a
        // table to an already-registered generated module), there is no
        // dependency to add.
        $ownerModule = $resolution->ownerModule !== $moduleOption ? $resolution->ownerModule : null;
        $ownerComposerName = $this->resolveOwnerComposerName($ownerModule);

        if ($resolution->ownerModule !== null && $resolution->ownerModule === $moduleOption) {
            $output->writeln(sprintf(
                '<comment>Note: --module (%s) is the module that declares this table in db_schema.xml. '
                . 'The generator emits a COMPLETE module (composer.json, registration.php, module.xml, '
                . 'di.xml, acl.xml, menu.xml, routes.xml); writing into an existing module collides with '
                . 'those files, and --force overwrites them. Prefer a separate admin module, e.g. '
                . '--module=%sAdmin, which the generator wires to depend on %s.</comment>',
                $moduleOption,
                $moduleOption,
                $moduleOption
            ));
        }

        try {
            $options = $this->buildOptions($input, $moduleOption, $ownerModule, $ownerComposerName);
        } catch (\InvalidArgumentException $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');
            return Command::FAILURE;
        }

        $unknownColumns = $this->findUnknownColumns($options, array_keys($resolution->table->columns));
        if ($unknownColumns !== []) {
            $output->writeln(sprintf(
                '<error>Unknown column(s) referenced by flags: %s. Table "%s" columns: %s.</error>',
                implode(', ', $unknownColumns),
                $resolution->table->name,
                implode(', ', array_keys($resolution->table->columns))
            ));
            return Command::FAILURE;
        }

        try {
            $plan = $this->crudPlanFactory->create($resolution->table, $options);
        } catch (\InvalidArgumentException $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');
            return Command::FAILURE;
        }

        $this->printReservedAccessorWarning($output, $plan);

        $files = $this->crudGenerator->render($plan);
        $result = $this->validationPipeline->validate($files);

        if ($options->dryRun) {
            $this->printPlanSummary($output, $plan, $files);
            $this->printValidationResult($output, $result);

            // A dry run is a preflight/CI gate: reflect a validation failure in
            // the exit code instead of always reporting success.
            return $result->isValid() ? Command::SUCCESS : Command::FAILURE;
        }

        if (!$result->isValid()) {
            $output->writeln('<error>Generated files failed validation; nothing was written:</error>');
            $this->printIssues($output, $result);
            return Command::FAILURE;
        }

        $baseDir = rtrim($this->directoryList->getRoot(), '/') . '/app/code/' . $plan->vendor . '/' . $plan->moduleName;

        try {
            $written = $this->fileWriter->write($files, $baseDir, $options->force);
        } catch (\RuntimeException $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');
            return Command::FAILURE;
        }

        $this->printWrittenFiles($output, $plan, $written);
        $this->printForeignKeyWarnings($output, $plan);
        $this->printNextSteps($output, $options);

        // --compile confirms the generated module compiles cleanly. A compile
        // failure is a failure of the requested operation (the files are already
        // written, so it is not rolled back), so it propagates to the exit code.
        if ($options->compile) {
            return $this->runDiCompile($output) === 0 ? Command::SUCCESS : Command::FAILURE;
        }

        return Command::SUCCESS;
    }

    /**
     * Runs `bin/magento setup:di:compile` as a child process, streaming its
     * output live. Returns its exit code.
     *
     * di:compile only compiles enabled modules, so for a freshly generated
     * module this validates the app as a whole (and any earlier run's now-enabled
     * module); it does not enable the new one for you. Enable it and re-run with
     * --compile to compile the generated module itself.
     */
    private function runDiCompile(OutputInterface $output): int
    {
        $root = rtrim($this->directoryList->getRoot(), '/');

        $output->writeln('');
        $output->writeln('<info>--compile: running bin/magento setup:di:compile ...</info>');

        // PHP_BINARY (the interpreter running this command), not a bare "php":
        // on hosts where "php" is a version-switcher wrapper the nested call is
        // otherwise rejected (same reasoning as PhpLintValidator).
        $process = new Process([PHP_BINARY, 'bin/magento', 'setup:di:compile'], $root);
        $process->setTimeout(null);
        $exit = $process->run(static function (string $type, string $buffer) use ($output): void {
            $output->write($buffer);
        });

        $output->writeln('');
        if ($exit === 0) {
            $output->writeln('<info>setup:di:compile completed successfully.</info>');
        } else {
            $output->writeln(sprintf(
                '<error>setup:di:compile failed (exit %d). The module was written; fix the reported '
                . 'errors and re-run the compile.</error>',
                $exit
            ));
        }

        return $exit;
    }

    /**
     * Interactive mode: asks for the module and the model name, derives the
     * table from them, and tries to resolve it via the same lookup the
     * non-interactive path uses (explicit --schema, else scanned modules).
     * When the derived table can't be found, the user is asked for the real
     * table name instead. Sets the "module", "entity" and "table"
     * input values as a side effect so the rest of execute() runs unchanged.
     *
     * Returns null (having already printed an error) if the fallback table
     * also fails to resolve.
     */
    private function runInteractivePrompts(InputInterface $input, OutputInterface $output): ?TableResolution
    {
        /** @var QuestionHelper $questionHelper */
        $questionHelper = $this->getHelper('question');

        $module = $input->getOption('module');
        if (!is_string($module) || trim($module) === '') {
            $module = (string) $questionHelper->ask($input, $output, $this->moduleQuestion());
            $input->setOption('module', $module);
        }

        $model = (string) $questionHelper->ask($input, $output, $this->modelQuestion());
        $input->setOption('entity', $model);

        $derivedTable = self::deriveTable($module, $model);

        try {
            $resolution = $this->resolveTable($input, $derivedTable);
            $input->setArgument('table', $derivedTable);
            return $resolution;
        } catch (\InvalidArgumentException $e) {
            $output->writeln(sprintf(
                '<comment>Derived table "%s" was not found (%s). Enter the actual table name.</comment>',
                $derivedTable,
                $e->getMessage()
            ));
        }

        $table = (string) $questionHelper->ask($input, $output, $this->tableQuestion());
        try {
            $resolution = $this->resolveTable($input, $table);
        } catch (\InvalidArgumentException $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');
            return null;
        }

        $input->setArgument('table', $table);
        return $resolution;
    }

    private function moduleQuestion(): Question
    {
        $question = new Question('Module (Vendor_Module): ');
        $question->setValidator(function (?string $answer): string {
            $answer = trim((string) $answer);
            if (preg_match(self::MODULE_PATTERN, $answer) !== 1) {
                throw new \RuntimeException(
                    'Module must look like "Vendor_Module" (PascalCase vendor and module, joined by an underscore).'
                );
            }
            return $answer;
        });
        return $question;
    }

    private function modelQuestion(): Question
    {
        $question = new Question('Model name (PascalCase, e.g. Post): ');
        $question->setValidator(function (?string $answer): string {
            $answer = trim((string) $answer);
            if (preg_match(self::MODEL_PATTERN, $answer) !== 1) {
                throw new \RuntimeException('Model name must be PascalCase, e.g. "Post" or "BlogPost".');
            }
            return $answer;
        });
        return $question;
    }

    private function tableQuestion(): Question
    {
        $question = new Question('Table name: ');
        $question->setValidator(function (?string $answer): string {
            $answer = trim((string) $answer);
            if ($answer === '') {
                throw new \RuntimeException('Table name cannot be empty.');
            }
            return $answer;
        });
        return $question;
    }

    /**
     * Derives a table name from a "Vendor_Module" module and a PascalCase
     * model name: {vendor}_{module}_{model}, all lower snake_case.
     *
     * Examples: deriveTable('Vendor_Module', 'Post') === 'vendor_module_post'
     *           deriveTable('Vendor_Module', 'BlogPost') === 'vendor_module_blog_post'
     */
    public static function deriveTable(string $module, string $model): string
    {
        $parts = explode('_', $module, 2);
        $vendor = $parts[0] ?? '';
        $moduleName = $parts[1] ?? '';

        return sprintf(
            '%s_%s_%s',
            strtolower($vendor),
            strtolower($moduleName),
            self::toSnakeCase($model)
        );
    }

    private static function toSnakeCase(string $value): string
    {
        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $value));
    }

    private function resolveTable(InputInterface $input, string $table): TableResolution
    {
        $schemaOption = $input->getOption('schema');
        if (is_string($schemaOption) && trim($schemaOption) !== '') {
            $tableDefinition = $this->dbSchemaReader->readFromFile($schemaOption, $table);
            return new TableResolution($tableDefinition, $this->inferOwnerModule($schemaOption));
        }

        $modulePaths = [];
        foreach ($this->registeredModulePaths() as $moduleName => $modulePath) {
            $modulePaths[$moduleName] = rtrim($modulePath, '/') . '/etc/db_schema.xml';
        }

        return $this->dbSchemaReader->readFromModules($table, $modulePaths);
    }

    /**
     * Best-effort reverse lookup for an explicit --schema path: which
     * registered module's directory contains it? Used only to populate the
     * generated module's dependency metadata; if no registered module
     * directory prefixes the path, no owner is recorded and none is emitted.
     */
    private function inferOwnerModule(string $schemaPath): ?string
    {
        $resolvedSchemaPath = realpath($schemaPath);
        if ($resolvedSchemaPath === false) {
            return null;
        }
        foreach ($this->registeredModulePaths() as $moduleName => $modulePath) {
            $resolvedModulePath = realpath($modulePath);
            if ($resolvedModulePath === false) {
                continue;
            }
            if (str_starts_with($resolvedSchemaPath, rtrim($resolvedModulePath, '/') . '/')) {
                return $moduleName;
            }
        }
        return null;
    }

    /**
     * Resolves the composer package name of $ownerModule by reading that
     * module's own composer.json. Returns null (skip, never guess) when the
     * owner is unknown or its composer.json/name field can't be read.
     */
    private function resolveOwnerComposerName(?string $ownerModule): ?string
    {
        if ($ownerModule === null) {
            return null;
        }
        $modulePath = $this->componentRegistrar->getPath(ComponentRegistrar::MODULE, $ownerModule);
        if (!is_string($modulePath) || $modulePath === '') {
            return null;
        }
        $composerPath = rtrim($modulePath, '/') . '/composer.json';
        if (!is_readable($composerPath)) {
            return null;
        }
        $contents = @file_get_contents($composerPath);
        if ($contents === false) {
            return null;
        }
        $decoded = json_decode($contents, true);
        if (!is_array($decoded) || !isset($decoded['name']) || !is_string($decoded['name']) || $decoded['name'] === '') {
            return null;
        }
        return $decoded['name'];
    }

    /**
     * @return array<string, string> Map of module name => module directory path.
     */
    private function registeredModulePaths(): array
    {
        return (array) $this->componentRegistrar->getPaths(ComponentRegistrar::MODULE);
    }

    private function buildOptions(
        InputInterface $input,
        string $module,
        ?string $ownerModule,
        ?string $ownerComposerName
    ): GeneratorOptions {
        $searchableOption = $input->getOption('searchable');
        $gridColsOption = $input->getOption('grid-cols');
        $sortOrderOption = $input->getOption('sort-order');

        return new GeneratorOptions(
            $module,
            $this->nullableOption($input, 'entity'),
            $this->nullableOption($input, 'label'),
            GeneratorOptions::parseList($this->stringOption($input, 'exclude')),
            GeneratorOptions::parseList($this->stringOption($input, 'hidden')),
            GeneratorOptions::parseList($this->stringOption($input, 'readonly')),
            GeneratorOptions::parseList($this->stringOption($input, 'wysiwyg')),
            $this->parseSelect($this->stringOption($input, 'select')),
            is_string($searchableOption) ? GeneratorOptions::parseList($searchableOption) : null,
            is_string($gridColsOption) ? GeneratorOptions::parseList($gridColsOption) : null,
            $this->nullableOption($input, 'menu-parent'),
            $this->nullableOption($input, 'menu-title'),
            is_string($sortOrderOption) && trim($sortOrderOption) !== '' ? (int) $sortOrderOption : null,
            $this->nullableOption($input, 'acl'),
            $this->nullableOption($input, 'route'),
            (bool) $input->getOption('dry-run'),
            (bool) $input->getOption('force'),
            (bool) $input->getOption('compile'),
            $ownerModule,
            $ownerComposerName,
        );
    }

    /**
     * @return array<string, string>
     */
    private function parseSelect(?string $value): array
    {
        $result = [];
        foreach (GeneratorOptions::parseList($value) as $pair) {
            $parts = explode(':', $pair, 2);
            if (count($parts) !== 2 || trim($parts[0]) === '' || trim($parts[1]) === '') {
                throw new \InvalidArgumentException(sprintf(
                    'Malformed --select entry "%s"; expected "column:source" (e.g. status:vendor.module.status).',
                    $pair
                ));
            }
            $result[trim($parts[0])] = trim($parts[1]);
        }
        return $result;
    }

    /**
     * Column names referenced by the column-targeting flags (--exclude, --hidden,
     * --readonly, --wysiwyg, --select, --searchable, --grid-cols) that do not
     * exist on the table. A typo like --exclude=titel would otherwise be a silent
     * no-op.
     *
     * @param string[] $validColumns
     * @return string[]
     */
    private function findUnknownColumns(GeneratorOptions $options, array $validColumns): array
    {
        $referenced = array_merge(
            $options->exclude,
            $options->hidden,
            $options->readonly,
            $options->wysiwyg,
            array_keys($options->select),
            $options->searchable ?? [],
            $options->gridCols ?? []
        );
        $valid = array_flip($validColumns);
        $unknown = [];
        foreach (array_unique($referenced) as $name) {
            if (!isset($valid[$name])) {
                $unknown[] = $name;
            }
        }

        return $unknown;
    }

    private function stringOption(InputInterface $input, string $name): ?string
    {
        $value = $input->getOption($name);
        return is_string($value) ? $value : null;
    }

    private function nullableOption(InputInterface $input, string $name): ?string
    {
        $value = $this->stringOption($input, $name);
        if ($value === null || trim($value) === '') {
            return null;
        }
        return trim($value);
    }

    /**
     * @param GeneratedFile[] $files
     */
    private function printPlanSummary(OutputInterface $output, CrudPlan $plan, array $files): void
    {
        $output->writeln(sprintf(
            '<info>Plan: %s -> entity "%s" on table "%s" (%d files). The module author should review the '
                . 'generated grid and form before running setup:upgrade.</info>',
            $plan->module,
            $plan->entity,
            $plan->table,
            count($files)
        ));
        $output->writeln(sprintf('Grid: %s.json  Form: %s.json  ACL: %s', $plan->gridId, $plan->formId, $plan->aclResource));
        $output->writeln('Columns:');
        foreach ($plan->columns as $name => $mapped) {
            $output->writeln(sprintf(
                '  %-24s form=%-10s grid=%-6s%s',
                $name,
                $mapped->formField ?? '-',
                $mapped->gridType ?? '-',
                $mapped->optionSource !== null ? (' source=' . $mapped->optionSource) : ''
            ));
        }
    }

    private function printValidationResult(OutputInterface $output, ValidationResult $result): void
    {
        if ($result->isValid()) {
            $output->writeln('<info>Validation: OK</info>');
            return;
        }
        $output->writeln('<error>Validation: FAILED</error>');
        $this->printIssues($output, $result);
    }

    private function printIssues(OutputInterface $output, ValidationResult $result): void
    {
        foreach ($result->issues() as $issue) {
            $output->writeln(sprintf('  <error>%s: %s</error>', $issue['path'], $issue['message']));
        }
    }

    /**
     * @param string[] $written
     */
    private function printWrittenFiles(OutputInterface $output, CrudPlan $plan, array $written): void
    {
        $output->writeln(sprintf('<info>Generated %d files for %s:</info>', count($written), $plan->module));
        foreach ($written as $path) {
            $output->writeln('  ' . $path);
        }
    }

    /**
     * Warns about any columns whose typed get{Studly}()/set{Studly}() accessor
     * pair was skipped because the column's PascalCase name collides with a
     * method already declared on DataObject/AbstractModel (see
     * PhpFileGenerator::RESERVED_ACCESSOR_NAMES). The KEY constant is still
     * generated, and the value is still reachable via the inherited
     * getData('<column>')/setData('<column>', ...).
     */
    private function printReservedAccessorWarning(OutputInterface $output, CrudPlan $plan): void
    {
        $skipped = [];
        foreach ($plan->columns as $name => $mapped) {
            if (!PhpFileGenerator::emitsAccessor($mapped->studly())) {
                $skipped[] = $name;
            }
        }
        if ($skipped === []) {
            return;
        }
        $output->writeln(sprintf(
            '<comment>Typed accessors skipped for column(s) reserved by DataObject/AbstractModel: %s '
                . '(use getData()/setData() with the column name instead).</comment>',
            implode(', ', $skipped)
        ));
    }

    private function printForeignKeyWarnings(OutputInterface $output, CrudPlan $plan): void
    {
        $needsSource = $this->formDefinitionBuilder->foreignKeysNeedingSource($plan);
        if ($needsSource === []) {
            return;
        }
        $output->writeln('');
        $output->writeln('<comment>These foreign key columns have no known option source; edit the generated '
            . 'form.json to add one before shipping:</comment>');
        foreach ($needsSource as $column) {
            $output->writeln('  - ' . $column);
        }
    }

    private function printNextSteps(OutputInterface $output, GeneratorOptions $options): void
    {
        $output->writeln('');
        $output->writeln('<info>Next steps:</info>');
        $output->writeln('  1. bin/magento setup:upgrade');
        $output->writeln('  2. bin/magento setup:di:compile');
        $output->writeln('  3. bin/magento cache:flush');
        $output->writeln('  4. Have the module author manually verify the generated grid and form in the '
            . 'admin UI before shipping.');

        if ($options->compile) {
            $output->writeln('');
            $output->writeln('<comment>--compile was set: setup:di:compile will run below.</comment>');
        }
    }
}
