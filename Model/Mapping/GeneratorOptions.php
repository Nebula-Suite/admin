<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Model\Mapping;

class GeneratorOptions
{
    /**
     * @param string[] $exclude
     * @param string[] $hidden
     * @param string[] $readonly
     * @param string[] $wysiwyg
     * @param array<string, string> $select
     * @param string[]|null $searchable
     * @param string[]|null $gridCols
     */
    public function __construct(
        public readonly string $module,
        public readonly ?string $entity = null,
        public readonly ?string $label = null,
        public readonly array $exclude = [],
        public readonly array $hidden = [],
        public readonly array $readonly = [],
        public readonly array $wysiwyg = [],
        public readonly array $select = [],
        public readonly ?array $searchable = null,
        public readonly ?array $gridCols = null,
        public readonly ?string $menuParent = null,
        public readonly ?string $menuTitle = null,
        public readonly ?int $sortOrder = null,
        public readonly ?string $acl = null,
        public readonly ?string $route = null,
        public readonly bool $dryRun = false,
        public readonly bool $force = false,
        public readonly bool $compile = false,
        public readonly ?string $ownerModule = null,
        public readonly ?string $ownerComposerName = null,
    ) {
    }

    /**
     * @return string[]
     */
    public static function parseList(?string $value): array
    {
        if ($value === null || trim($value) === '') {
            return [];
        }
        return array_values(array_filter(array_map('trim', explode(',', $value)), static fn ($v) => $v !== ''));
    }
}
