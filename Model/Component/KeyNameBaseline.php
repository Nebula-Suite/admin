<?php

declare(strict_types=1);

namespace Nebula\Component\Model\Component;

/**
 * The debt ledger for KeyNameValidator: `key-name-baseline.json` beside this class.
 *
 * When the key-name rules first ran (#172), 22 shipped keys already violated the form
 * field-key pattern and their screens demonstrably work. #208 settled that question by
 * loosening the pattern rather than renaming the keys, so all 22 entries went stale in one
 * change and the ledger is now EMPTY. It stays here because the mechanism is the point: a
 * new violation blocks immediately, and anything added to the ledger has to justify itself.
 *
 * Two properties are deliberate, in the phpstan-baseline tradition. An entry only excuses
 * the one (definition, pointer, key) triple it names. And an entry whose violation no
 * longer occurs is STALE and fails the lint via staleEntries(), so fixing a key retires
 * its entry in the same change and debt cannot be silently re-added under an old one.
 */
class KeyNameBaseline
{
    /** @var list<array{definition: string, pointer: string, key: string, reason: string}>|null */
    private ?array $entries = null;

    /**
     * The ledger is empty on main, so its two behaviours can only be exercised against a
     * fixture. Callers pass nothing; tests pass a path.
     *
     * @param string|null $path ledger file to read, defaulting to the shipped one
     */
    public function __construct(private readonly ?string $path = null)
    {
    }

    /** @var array<int, bool> ledger indexes matched during this run */
    private array $used = [];

    /**
     * Split violations into those the ledger excuses and those that block.
     *
     * @param string $definition kind-qualified basename, e.g. "form/store_group_edit.json"
     * @param list<array{pointer: string, key: string, pattern: string}> $violations
     * @return list<array{pointer: string, key: string, pattern: string}> violations NOT in the ledger
     */
    public function filter(string $definition, array $violations): array
    {
        $remaining = [];

        foreach ($violations as $violation) {
            $index = $this->indexOf($definition, $violation['pointer'], $violation['key']);
            if ($index === null) {
                $remaining[] = $violation;
            } else {
                $this->used[$index] = true;
            }
        }

        return $remaining;
    }

    /**
     * Ledger entries whose violation no longer occurred this run. Only meaningful after a
     * FULL scan: a partial (--path) run has not seen the other definitions, so their
     * entries being unused proves nothing.
     *
     * @return list<string> human-readable stale errors; empty when the ledger is honest
     */
    public function staleEntries(): array
    {
        $stale = [];

        foreach ($this->entries() as $index => $entry) {
            if (!isset($this->used[$index])) {
                $stale[] = sprintf(
                    'key-name-baseline.json: stale entry for %s [%s] key "%s" — the violation no longer occurs; '
                    . 'remove the entry in the same change that fixed the key',
                    $entry['definition'],
                    $entry['pointer'],
                    $entry['key']
                );
            }
        }

        return $stale;
    }

    private function indexOf(string $definition, string $pointer, string $key): ?int
    {
        foreach ($this->entries() as $index => $entry) {
            if ($entry['definition'] === $definition && $entry['pointer'] === $pointer && $entry['key'] === $key) {
                return $index;
            }
        }

        return null;
    }

    /** @return list<array{definition: string, pointer: string, key: string, reason: string}> */
    private function entries(): array
    {
        if ($this->entries === null) {
            $raw = file_get_contents($this->path ?? __DIR__ . '/key-name-baseline.json');
            $decoded = $raw === false ? [] : json_decode($raw, true);
            $this->entries = is_array($decoded) && is_array($decoded['entries'] ?? null)
                ? array_values($decoded['entries'])
                : [];
        }

        return $this->entries;
    }
}
