<?php

declare(strict_types=1);

namespace Nebula\Component\Api\V1;

/**
 * Alias → \Nebula\Component\Api\V1\FormSaveHandlerInterface registry.
 *
 * @api
 */
interface SaveHandlerRegistryInterface
{
    public function register(string $alias, string $className): void;

    /**
     * @throws \Nebula\Component\Exception\UnknownAliasException
     */
    public function get(string $alias): \Nebula\Component\Api\V1\FormSaveHandlerInterface;

    public function has(string $alias): bool;

    /**
     * @return array<string, string> alias → classname map
     */
    public function all(): array;
}
