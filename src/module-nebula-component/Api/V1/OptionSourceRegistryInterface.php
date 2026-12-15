<?php

declare(strict_types=1);

namespace Nebula\Component\Api\V1;

/**
 * Alias → option-source registry used by form fields that declare
 * `"optionsSource": "<alias>"`.
 *
 * A source is either a \Magento\Framework\Data\OptionSourceInterface or any
 * object exposing `toOptionArray()`; most of Magento's option sources predate
 * that interface. See OptionSourceRegistry::assertInstance().
 *
 * @api
 */
interface OptionSourceRegistryInterface
{
    public function register(string $alias, string $className): void;

    /**
     * @return object a \Magento\Framework\Data\OptionSourceInterface, or any
     *                object exposing `toOptionArray()`
     * @throws \Nebula\Component\Exception\UnknownAliasException
     */
    public function get(string $alias): object;

    public function has(string $alias): bool;

    /**
     * @return array<string, string> alias → classname map
     */
    public function all(): array;
}
