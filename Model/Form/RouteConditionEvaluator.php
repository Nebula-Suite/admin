<?php

declare(strict_types=1);

namespace Nebula\Form\Model\Form;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\Registry;

/**
 * Decides whether the current request satisfies a definition's `routeWhen`
 * block — the guard that lets several forms share one admin full-action-name.
 *
 * Why a route is not enough. `RouteFormMap` keys on the full action name, and
 * for most pages that is a faithful identity. It is not for controllers that
 * forward: core's `EditWebsite` and `EditGroup` register a `store_type` in the
 * registry and then `forward('editStore')`, so three URLs, three entity types
 * and three form definitions all arrive as `adminhtml_system_store_editstore`.
 * The thing that tells them apart is state the controller left behind, and a
 * form definition had no way to read it. Same shape on URL rewrite, where the
 * mode is a request param rather than a registry value.
 *
 * Shape:
 *
 *     "routeWhen": {
 *       "registry": { "store_type": "website" },
 *       "param":    { "product": null, "category": null }
 *     }
 *
 * Every entry must hold for the definition to claim the route (AND, not OR).
 * Three kinds of expectation, which between them cover what the callers need:
 *
 *   - a scalar — the value must be present and equal, compared as strings so a
 *     numeric param out of a URL matches a number in JSON;
 *   - `null`   — the key must be **absent**. Mirrors core's `Request::has()`,
 *     which is what the URL rewrite controller switches on, so `?product=`
 *     with an empty value counts as present here too;
 *   - `true`   — the key must be present, whatever its value.
 *
 * Fails closed. An unknown source, or a malformed block, means "does not
 * match", so the definition simply does not mount and the legacy page renders
 * alone. The opposite default would mount a Nebula form beside a core one,
 * which is the failure mode this whole family of plugins exists to prevent.
 */
class RouteConditionEvaluator
{
    /** @var array<int, string> Sources a `routeWhen` block may read from. */
    private const SOURCES = ['registry', 'param'];

    public function __construct(
        private readonly Registry $registry,
        private readonly RequestInterface $request
    ) {
    }

    /**
     * @param array<string, mixed> $conditions Normalised `routeWhen` block; an
     *        empty array is an unconditional claim and always matches.
     */
    public function matches(array $conditions): bool
    {
        foreach ($conditions as $source => $expectations) {
            if (!in_array($source, self::SOURCES, true) || !is_array($expectations)) {
                return false;
            }

            foreach ($expectations as $key => $expected) {
                if (!$this->satisfies($this->read((string) $source, (string) $key), $expected)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @return mixed Null when the key carries no value on this request.
     */
    private function read(string $source, string $key): mixed
    {
        return match ($source) {
            'registry' => $this->registry->registry($key),
            'param' => $this->request->getParam($key),
            default => null,
        };
    }

    private function satisfies(mixed $actual, mixed $expected): bool
    {
        if ($expected === null) {
            return $actual === null;
        }

        if ($expected === true) {
            return $actual !== null;
        }

        if (is_scalar($expected) && (is_scalar($actual) || $actual === null)) {
            // Registry values arrive as PHP scalars and params as strings, so
            // compare as strings rather than making the JSON author guess the
            // runtime type. Absent never equals a wanted value.
            return $actual !== null && (string) $actual === (string) $expected;
        }

        return false;
    }
}
