<?php

declare(strict_types=1);

namespace Nebula\Component\Console\Command;

use JsonSchema\SchemaStorage;
use JsonSchema\Validator;
use Magento\Framework\Filesystem\Driver\File as FileDriver;
use Magento\Framework\Module\Dir\Reader as DirReader;
use Magento\Framework\Module\ModuleListInterface;
use Nebula\Component\Model\Component\FieldTypeValidator;
use Nebula\Component\Model\Component\KeyNameBaseline;
use Nebula\Component\Model\Component\KeyNameValidator;
use Nebula\Component\Model\Component\ReferenceValidator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Strict JSON Schema validator for Nebula definitions.
 *
 * Validates every grid/form/snippet/component JSON against the Draft 2020-12
 * schemas shipped under NebulaComponent/schemas/. Supports `--fix` to reformat
 * files (alphabetize columns, auto-position, 2-space indent, trailing newline).
 */
class LintCommand extends Command
{
    private const SCHEMA_DIR = __DIR__ . '/../../schemas';

    /** @var array<string, string> directory slug => schema filename */
    private const SCHEMA_MAP = [
        'grid'         => 'grid.schema.json',
        'form'         => 'form.schema.json',
        'form_eav'     => 'eav-form.schema.json',
        'snippet'      => 'snippet.schema.json',
        'component'    => 'component.schema.json',
    ];

    /** @var array<string, list<array{path: string, data: \stdClass}>>|null component name => definitions in module load order */
    private ?array $componentChain = null;

    public function __construct(
        private readonly DirReader $dirReader,
        private readonly FileDriver $fileDriver,
        private readonly ModuleListInterface $moduleList,
        private readonly ReferenceValidator $referenceValidator,
        private readonly KeyNameValidator $keyNameValidator,
        private readonly KeyNameBaseline $keyNameBaseline,
        private readonly FieldTypeValidator $fieldTypeValidator,
        ?string $name = null,
    ) {
        parent::__construct($name);
    }

    protected function configure(): void
    {
        $this->setName('nebula:lint')
            ->setDescription('Validate every Nebula JSON definition against its Draft 2020-12 schema.')
            ->addOption('fix', null, InputOption::VALUE_NONE, 'Apply automated fixes (reformat, alphabetize, auto-position)')
            ->addOption('no-strict', null, InputOption::VALUE_NONE, 'Relax validation: skip additionalProperties checks')
            ->addOption(
                'path',
                null,
                InputOption::VALUE_REQUIRED,
                'Validate a single file or directory instead of scanning all enabled modules'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $fix    = (bool) $input->getOption('fix');
        $strict = !$input->getOption('no-strict');
        $path   = $input->getOption('path');

        $files = $path !== null
            ? $this->collectFilesFromPath((string) $path)
            : $this->collectFilesFromModules();

        if ($files === []) {
            $output->writeln('<comment>No Nebula JSON definitions found.</comment>');
            return Command::SUCCESS;
        }

        $schemas     = $this->loadSchemas();
        $totalErrors = 0;
        $fixed       = 0;
        $passed      = 0;

        foreach ($files as $file => $kind) {
            if ($fix) {
                $didFix = $this->applyFixes($file, $kind);
                if ($didFix) {
                    $fixed++;
                }
            }

            $errors = $this->validate($file, $kind, $schemas, $strict);

            if ($errors === []) {
                $passed++;
                continue;
            }

            $output->writeln('<comment>' . $file . '</comment>');
            foreach ($errors as $err) {
                $output->writeln('  <fg=red>' . $err . '</>');
                $totalErrors++;
            }
        }

        // Stale ledger entries only prove anything on a full scan; a --path run has not
        // looked at the definitions the other entries belong to.
        if ($path === null) {
            foreach ($this->keyNameBaseline->staleEntries() as $staleError) {
                $output->writeln('  <fg=red>' . $staleError . '</>');
                $totalErrors++;
            }
        }

        $output->writeln('');

        if ($totalErrors === 0) {
            $output->writeln(sprintf(
                '<info>All %d Nebula definitions pass schema validation.</info>',
                $passed
            ));
            if ($fix && $fixed > 0) {
                $output->writeln(sprintf('<info>%d file(s) auto-fixed.</info>', $fixed));
            }
            return Command::SUCCESS;
        }

        $output->writeln(sprintf(
            '<fg=red>%d error(s) across %d file(s). %d file(s) passed.</>',
            $totalErrors,
            count($files) - $passed,
            $passed
        ));
        if ($fix && $fixed > 0) {
            $output->writeln(sprintf('<info>%d file(s) auto-fixed.</info>', $fixed));
        }

        return Command::FAILURE;
    }

    /**
     * @return array<string, string> absolute file path => definition kind
     */
    private function collectFilesFromModules(): array
    {
        $result = [];

        foreach ($this->moduleList->getNames() as $moduleName) {
            try {
                $moduleDir = $this->dirReader->getModuleDir('', $moduleName);
            } catch (\Throwable) {
                continue;
            }

            foreach (['grid', 'form', 'snippet', 'component'] as $kind) {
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
                    if (!str_ends_with($entry, '.json')) {
                        continue;
                    }
                    $result[$entry] = $kind;
                }
            }
        }

        return $result;
    }

    /**
     * @return array<string, string>
     */
    private function collectFilesFromPath(string $path): array
    {
        $result = [];

        if (is_file($path) && str_ends_with($path, '.json')) {
            $kind = $this->guessKindFromPath($path);
            if ($kind !== null) {
                $result[$path] = $kind;
            }
            return $result;
        }

        if (!is_dir($path)) {
            return [];
        }

        $iter = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS)
        );
        /** @var \SplFileInfo $item */
        foreach ($iter as $item) {
            if (!$item->isFile() || $item->getExtension() !== 'json') {
                continue;
            }
            $full = (string) $item->getRealPath();
            $kind = $this->guessKindFromPath($full);
            if ($kind !== null) {
                $result[$full] = $kind;
            }
        }

        return $result;
    }

    private function guessKindFromPath(string $file): ?string
    {
        foreach (['grid', 'form', 'snippet', 'component'] as $kind) {
            if (str_contains($file, '/view/adminhtml/' . $kind . '/')) {
                return $kind;
            }
        }
        return null;
    }

    /**
     * @return array<string, object> schema key => decoded schema object
     */
    private function loadSchemas(): array
    {
        $schemas = [];
        foreach (self::SCHEMA_MAP as $key => $filename) {
            $path = self::SCHEMA_DIR . '/' . $filename;
            $raw  = file_get_contents($path);
            if ($raw === false) {
                throw new \RuntimeException('Cannot read schema ' . $path);
            }
            $decoded = json_decode($raw);
            if ($decoded === null) {
                throw new \RuntimeException('Cannot decode schema ' . $path . ': ' . json_last_error_msg());
            }
            $schemas[$key] = $decoded;
        }
        return $schemas;
    }

    /**
     * @param array<string, object> $schemas
     * @return array<int, string>
     */
    private function validate(string $file, string $kind, array $schemas, bool $strict): array
    {
        $errors = [];

        try {
            $raw = $this->fileDriver->fileGetContents($file);
        } catch (\Throwable $e) {
            return ['Cannot read file: ' . $e->getMessage()];
        }

        $dataObj = json_decode($raw);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return ['Invalid JSON: ' . json_last_error_msg()];
        }

        $dataArr = json_decode($raw, true);

        if ($kind === 'component' && $dataObj instanceof \stdClass) {
            $dataObj = $this->withUpstreamComponents($file, $dataObj);
            $dataArr = json_decode((string) json_encode($dataObj), true);
        }

        $schemaKey = $kind;
        if ($kind === 'form' && is_array($dataArr) && ($dataArr['type'] ?? null) === 'eav') {
            $schemaKey = 'form_eav';
        }

        if (!isset($schemas[$schemaKey])) {
            return ['No schema for kind "' . $kind . '"'];
        }

        $storage = new SchemaStorage();
        $storage->addSchema('file://nebula/form.v1.json', $schemas['form']);
        $storage->addSchema('https://docs.nebula-suite.io/schemas/form.v1.json', $schemas['form']);

        $validator = new Validator(new \JsonSchema\Constraints\Factory($storage));
        // Strict validation: no type coercion, no default injection.
        $validator->validate($dataObj, $schemas[$schemaKey], 0);

        if (!$validator->isValid()) {
            foreach ($validator->getErrors() as $err) {
                $property = (string) ($err['property'] ?? '');
                $pointer  = $property === '' ? '#' : '#/' . $this->toJsonPointer($property);
                $errors[] = sprintf('[%s] %s', $pointer, $err['message']);
            }
        }

        // Additional structural rules not expressible in JSON Schema — plus one that is
        // expressed there and enforced nowhere else: the library validates in a mode whose
        // constraint chain has no `propertyNames`, so every key-name pattern the schemas
        // declare is inert until checked here (#172). Violations already shipped when the
        // rules first ran are excused by the committed ledger beside the validator; a
        // ledger entry whose violation disappears fails the full scan as stale.
        if (is_array($dataArr)) {
            $violations = $this->keyNameValidator->violations($dataArr, $schemas[$schemaKey], [
                'file://nebula/form.v1.json' => $schemas['form'],
                'https://docs.nebula-suite.io/schemas/form.v1.json' => $schemas['form'],
            ]);
            $definitionId = $kind . '/' . basename($file);
            foreach ($this->keyNameBaseline->filter($definitionId, $violations) as $violation) {
                $errors[] = sprintf(
                    '[%s] key "%s" does not match %s',
                    $violation['pointer'],
                    $violation['key'],
                    $violation['pattern']
                );
            }
        }
        if (is_array($dataArr) && $schemaKey === 'form') {
            // The schema's pattern branch accepts any lower-case identifier, so an
            // unregistered type lints clean and falls through to a text input (#349).
            foreach ($this->fieldTypeValidator->validate($dataArr, $schemas['form']) as $fieldTypeError) {
                $errors[] = $fieldTypeError;
            }
        }
        if (is_array($dataArr)) {
            $basename = basename($file, '.json');
            if (isset($dataArr['id']) && is_string($dataArr['id']) && $dataArr['id'] !== $basename) {
                $errors[] = sprintf('[#/id] value "%s" must match filename "%s"', $dataArr['id'], $basename);
            }
            if ($kind === 'component') {
                // The `references` map points at this component's own fields and at resolvers
                // registered elsewhere, so neither end is expressible in JSON Schema.
                foreach ($this->referenceValidator->validate($dataArr) as $referenceError) {
                    $errors[] = $referenceError;
                }
            }
            if ($kind === 'component' && isset($dataArr['name']) && is_string($dataArr['name'])) {
                $normalized = str_replace('-', '_', $dataArr['name']);
                if ($normalized !== $basename) {
                    $errors[] = sprintf(
                        '[#/name] value "%s" must match filename "%s" (dashes become underscores in filenames)',
                        $dataArr['name'],
                        $basename
                    );
                }
            }
        }

        // `--no-strict` is reserved for future use; today every schema is strict via additionalProperties: false.
        unset($strict);

        return $errors;
    }

    /**
     * Overlay a component definition on the same-named definitions of the modules loaded
     * before it, the way the Registry deep-merges them at runtime, so an override stub
     * (a module swapping only the template) lints as the definition that actually ships.
     *
     * @param string $file
     * @param \stdClass $definition
     * @return \stdClass
     */
    private function withUpstreamComponents(string $file, \stdClass $definition): \stdClass
    {
        if (!isset($definition->name) || !is_string($definition->name)) {
            return $definition;
        }

        $self   = realpath($file) ?: $file;
        $merged = null;
        foreach ($this->componentChain()[$definition->name] ?? [] as $upstream) {
            if ($upstream['path'] === $self) {
                return $merged === null ? $definition : $this->mergeJson($merged, $definition);
            }
            $merged = $merged === null ? $upstream['data'] : $this->mergeJson($merged, $upstream['data']);
        }

        // Not part of any enabled module (a loose --path file): nothing to overlay.
        return $definition;
    }

    /**
     * Collect every enabled module's component definitions by name, in module load order.
     *
     * @return array<string, list<array{path: string, data: \stdClass}>>
     */
    private function componentChain(): array
    {
        if ($this->componentChain !== null) {
            return $this->componentChain;
        }

        $this->componentChain = [];
        foreach ($this->collectFilesFromModules() as $file => $kind) {
            if ($kind !== 'component') {
                continue;
            }
            try {
                $data = json_decode($this->fileDriver->fileGetContents($file));
            } catch (\Throwable) {
                continue;
            }
            if (!$data instanceof \stdClass || !isset($data->name) || !is_string($data->name)) {
                continue;
            }
            $this->componentChain[$data->name][] = ['path' => realpath($file) ?: $file, 'data' => $data];
        }

        return $this->componentChain;
    }

    /**
     * Mirror array_replace_recursive on decoded JSON while keeping objects and lists apart,
     * so an empty `{}` still validates as an object.
     *
     * @param mixed $base
     * @param mixed $overlay
     * @return mixed
     */
    private function mergeJson(mixed $base, mixed $overlay): mixed
    {
        if ($base instanceof \stdClass && $overlay instanceof \stdClass) {
            $result = clone $base;
            foreach (get_object_vars($overlay) as $key => $value) {
                $result->$key = property_exists($result, (string) $key)
                    ? $this->mergeJson($result->$key, $value)
                    : $value;
            }
            return $result;
        }

        if (is_array($base) && is_array($overlay)) {
            foreach ($overlay as $index => $value) {
                $base[$index] = array_key_exists($index, $base) ? $this->mergeJson($base[$index], $value) : $value;
            }
            return $base;
        }

        return $overlay;
    }

    private function toJsonPointer(string $property): string
    {
        // justinrainbow emits paths like "columns.name" or "layout[1].children[0]".
        // Convert to JSON Pointer (slash-separated, array indexes as numbers).
        $pointer = str_replace('.', '/', $property);
        $pointer = preg_replace('/\[(\d+)]/', '/$1', $pointer) ?? $pointer;
        return ltrim($pointer, '/');
    }

    private function applyFixes(string $file, string $kind): bool
    {
        try {
            $raw = $this->fileDriver->fileGetContents($file);
        } catch (\Throwable) {
            return false;
        }

        $data = json_decode($raw, true);
        if (!is_array($data)) {
            return false;
        }

        $before = $raw;

        if ($kind === 'grid' && isset($data['columns']) && is_array($data['columns'])) {
            $data['columns'] = $this->autoPosition($data['columns']);
        }
        if ($kind === 'form') {
            if (isset($data['fieldsets']) && is_array($data['fieldsets'])) {
                foreach ($data['fieldsets'] as $fsKey => $fieldset) {
                    if (isset($fieldset['fields']) && is_array($fieldset['fields'])) {
                        $data['fieldsets'][$fsKey]['fields'] = $this->autoPosition($fieldset['fields']);
                    }
                }
            }
        }

        $encoded = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($encoded === false) {
            return false;
        }
        // Force 2-space indent (json_encode uses 4 spaces).
        $encoded = preg_replace_callback(
            '/^( +)/m',
            static fn (array $m) => str_repeat('  ', intdiv(strlen($m[1]), 4)),
            $encoded
        );
        $encoded = rtrim($encoded) . "\n";

        if ($encoded === $before) {
            return false;
        }

        try {
            $this->fileDriver->filePutContents($file, $encoded);
        } catch (\Throwable) {
            return false;
        }

        return true;
    }

    /**
     * Add incremental `position` keys to items that lack one. Preserves given positions.
     *
     * @param array<string, mixed> $map
     * @return array<string, mixed>
     */
    private function autoPosition(array $map): array
    {
        $seen = [];
        foreach ($map as $item) {
            if (is_array($item) && isset($item['position']) && is_int($item['position'])) {
                $seen[] = $item['position'];
            }
        }
        $next = empty($seen) ? 10 : (max($seen) + 10);

        foreach ($map as $key => $item) {
            if (!is_array($item)) {
                continue;
            }
            if (!isset($item['position'])) {
                $item['position'] = $next;
                $map[$key] = $item;
                $next += 10;
            }
        }

        return $map;
    }
}
