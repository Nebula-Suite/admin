<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Model\Generator;

use Nebula\CrudGenerator\Model\Mapping\MappedColumn;
use Nebula\CrudGenerator\Model\Plan\CrudPlan;
use Nebula\CrudGenerator\Model\Template\TemplateRenderer;

class PhpFileGenerator
{
    /**
     * PascalCase column names that collide with a public getter/setter already
     * declared on Magento\Framework\DataObject or Magento\Framework\Model\AbstractModel
     * (which every generated Model extends). Overriding one of these with a
     * typed accessor is fatal: the parent's untyped parameter (e.g.
     * DataObject::setData($key, $value = null)) can't be narrowed to a typed
     * one (e.g. setData(string $data): self) without a
     * "Declaration must be compatible" fatal error, and getResource()/getId()
     * are not simple data-bag reads at all (they touch internal state, not
     * $this->_data). Columns in this set still get their KEY constant and are
     * still reachable via the inherited getData('<column>')/setData(...); only
     * the typed accessor pair is skipped.
     *
     * @var string[]
     */
    public const RESERVED_ACCESSOR_NAMES = [
        'Data',
        'Id',
        'Resource',
        'EntityId',
        'OrigData',
        'IdFieldName',
        'ResourceName',
        'ResourceCollection',
        'Collection',
        'DataChanges',
        'HasDataChanges',
        'CacheTags',
        'StoredData',
        'EventPrefix',
        // Inherited Magento\Framework\DataObject accessors — a column mapping to
        // one of these studly names would generate a getter/setter whose typed
        // signature is incompatible with the parent's (a "Declaration must be
        // compatible" fatal).
        'DataByKey',
        'DataByPath',
        'DataUsingMethod',
    ];

    /** @var array<string, string> template file => target path (with {Entity} tokens) */
    private const MAP = [
        'registration.php.tpl' => 'registration.php',
        'data-interface.php.tpl' => 'Api/Data/{Entity}Interface.php',
        'search-results-interface.php.tpl' => 'Api/Data/{Entity}SearchResultsInterface.php',
        'repository-interface.php.tpl' => 'Api/{Entity}RepositoryInterface.php',
        'model.php.tpl' => 'Model/{Entity}.php',
        'repository.php.tpl' => 'Model/{Entity}Repository.php',
        'resource.php.tpl' => 'Model/ResourceModel/{Entity}.php',
        'collection.php.tpl' => 'Model/ResourceModel/{Entity}/Collection.php',
        'form-data-provider.php.tpl' => 'Model/DataProvider/{Entity}FormDataProvider.php',
        'controller-index.php.tpl' => 'Controller/Adminhtml/{Entity}/Index.php',
        'controller-new.php.tpl' => 'Controller/Adminhtml/{Entity}/NewAction.php',
        'controller-edit.php.tpl' => 'Controller/Adminhtml/{Entity}/Edit.php',
        'controller-save.php.tpl' => 'Controller/Adminhtml/{Entity}/Save.php',
        'controller-delete.php.tpl' => 'Controller/Adminhtml/{Entity}/Delete.php',
        'controller-massdelete.php.tpl' => 'Controller/Adminhtml/{Entity}/MassDelete.php',
    ];

    private readonly string $templateDir;

    public function __construct(
        private readonly TemplateRenderer $renderer,
        ?string $templateDir = null,
    ) {
        $this->templateDir = $templateDir ?? __DIR__ . '/../../templates/php';
    }

    /**
     * @return GeneratedFile[]
     */
    public function generate(CrudPlan $plan): array
    {
        $context = $this->context($plan);
        $files = [];
        foreach (self::MAP as $template => $target) {
            $path = str_replace('{Entity}', $plan->entity, $target);
            $body = rtrim($this->renderer->render($this->load($template), $context));
            // The {{#each}} accessor loop emits a trailing newline after the last
            // member, leaving a blank line between it and the file's closing brace
            // (a phpcs "closing brace must go on the next line after the body"
            // error). Collapse it so generated model/interface files are clean.
            $body = (string) preg_replace('/\n\s*\n(\})$/', "\n$1", $body);
            $files[] = new GeneratedFile($path, $body . "\n", 'php');
        }
        return $files;
    }

    /**
     * @return array<string, mixed>
     */
    private function context(CrudPlan $plan): array
    {
        return [
            'module' => $plan->module,
            'namespace' => $plan->namespace,
            'entity' => $plan->entity,
            'label' => $this->phpString($plan->label),
            'entityVariable' => $plan->entityVariable,
            'table' => $plan->table,
            'primaryKey' => $plan->primaryKey,
            // Type the id end-to-end by the PK's real PHP type instead of a hardcoded
            // int: "int" for an identity, "string" for a code/UUID PK, etc. This drives
            // getById()/deleteById() signatures and every id cast in the controllers and
            // data provider. primaryKeyEmpty is the falsy literal the Save controller
            // uses to decide "no id given => create" (0 for int, '' for string).
            'primaryKeyPhpType' => $plan->primaryKeyPhpType,
            'primaryKeyEmpty' => $plan->primaryKeyPhpType === 'int' ? '0' : "''",
            // Drive the Save controller's whitelist comment: an identity PK is excluded
            // from ALLOWED_FIELDS, a merchant-supplied PK is included. Both booleans are
            // exposed because the template engine has {{#if}} but no negation/else.
            'primaryKeyIsIdentity' => $plan->primaryKeyIsIdentity,
            'primaryKeyNotIdentity' => !$plan->primaryKeyIsIdentity,
            'aclResource' => $plan->aclResource,
            'menuTitle' => $this->phpString($plan->menuTitle),
            'columns' => array_map([$this, 'columnView'], array_values($plan->columns)),
            'writableFields' => $this->writableFields($plan),
        ];
    }

    /**
     * The form field keys the Save controller is allowed to persist: every column
     * that appears in the form, minus an auto-increment identity primary key (which
     * comes from the URL, never the request body). A merchant-supplied (non-identity)
     * primary key stays in the list because it must be set on create. The generated
     * Save filters the POST payload against this list so a crafted request cannot
     * mass-assign columns the form does not expose.
     *
     * @return array<int, array{name: string}>
     */
    private function writableFields(CrudPlan $plan): array
    {
        $fields = [];
        foreach ($plan->columns as $mapped) {
            if (!$mapped->inForm()) {
                continue;
            }
            // An auto-increment identity PK is assigned by the DB and comes from the
            // URL, never the request body — it stays out of the whitelist. A
            // merchant-supplied (non-identity) PK is a legitimate editable field that
            // MUST be persisted on create, so it belongs in the whitelist.
            if ($mapped->column->name === $plan->primaryKey && $plan->primaryKeyIsIdentity) {
                continue;
            }
            $fields[] = ['name' => $mapped->column->name];
        }
        return $fields;
    }

    /**
     * @return array<string, string|bool>
     */
    private function columnView(MappedColumn $mapped): array
    {
        $studly = $mapped->studly();
        return [
            'name' => $mapped->column->name,
            'constant' => strtoupper($mapped->column->name),
            'studly' => $studly,
            'camel' => $mapped->camel(),
            'phpType' => $mapped->phpType,
            'setterType' => ($mapped->setterNullable ? '?' : '') . $mapped->phpType,
            'emitAccessor' => self::emitsAccessor($studly),
        ];
    }

    /**
     * Whether a typed get{Studly}()/set{Studly}() pair is safe to emit for a
     * column whose PascalCase name is $studlyName. False for names reserved by
     * DataObject/AbstractModel (see RESERVED_ACCESSOR_NAMES).
     */
    public static function emitsAccessor(string $studlyName): bool
    {
        return !in_array($studlyName, self::RESERVED_ACCESSOR_NAMES, true);
    }

    /**
     * Escape a free-text value (entity label, menu title) for embedding in a
     * single-quoted PHP string literal. Every generated use of these values is
     * inside __('...'); without escaping, a label such as "Client's Orders"
     * would close the literal early and emit a file that does not parse.
     * DB-derived identifiers (table, primary key, column names) are not routed
     * through here — they are constrained to a safe identifier shape upstream.
     */
    private function phpString(string $value): string
    {
        return addcslashes($value, "\\'");
    }

    private function load(string $template): string
    {
        $path = $this->templateDir . '/' . $template;
        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new \RuntimeException(sprintf('Template "%s" not found.', $path));
        }
        return $contents;
    }
}
