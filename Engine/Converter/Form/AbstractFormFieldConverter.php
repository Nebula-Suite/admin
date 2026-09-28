<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Engine\Converter\Form;

use Psr\Log\LoggerInterface;
use Nebula\UiBridge\Api\NodeConverterInterface;
use Nebula\UiBridge\Engine\NodeContext;

abstract class AbstractFormFieldConverter implements NodeConverterInterface
{
    /**
     * Optional, and a plain property rather than a promoted readonly one: a converter built by hand in
     * a test still works without it, dependency injection always supplies it, and a subclass that
     * declares its own constructor and forgets to call this one leaves it null instead of uninitialised.
     */
    protected ?LoggerInterface $logger = null;

    public function __construct(?LoggerInterface $logger = null)
    {
        $this->logger = $logger;
    }

    public function supports(NodeContext $node): bool
    {
        return $this->isFieldType($node) && $this->matchesFormElement($node);
    }

    protected function isFieldType(NodeContext $node): bool
    {
        return $node->componentType === 'field'
            || str_starts_with($node->componentType, 'form.');
    }

    abstract protected function matchesFormElement(NodeContext $node): bool;

    /**
     * Build the canonical Nebula field shape shared by every converter.
     *
     * @return array<string, mixed>
     */
    protected function baseField(NodeContext $node, string $type): array
    {
        $cfg = $node->config;
        $field = [
            'name' => $node->name,
            'label' => $cfg['label'] ?? $node->name,
            'type' => $type,
        ];

        // Keep the UI identity separate from the provider/POST binding.
        $scope = (string) ($cfg['dataScope'] ?? $node->name);
        if ($scope !== '' && $scope !== $node->name) {
            $parts = explode('.', $scope);
            $binding = array_shift($parts);
            foreach ($parts as $part) {
                $binding .= '[' . $part . ']';
            }
            $field['submitName'] = $binding;
            $field['valuePath'] = $binding;
        }
        foreach (['disabled', 'visible', 'readonly'] as $flag) {
            if (array_key_exists($flag, $cfg)) {
                $field[$flag] = filter_var($cfg[$flag], FILTER_VALIDATE_BOOLEAN);
            }
        }

        $validation = $this->mapValidation($cfg);
        $this->reportDroppedValidation($node, $cfg);
        if (isset($validation['required'])) {
            $field['required'] = true;
        }
        if ($validation !== []) {
            $field['validation'] = $validation;
        }

        if (isset($cfg['notice'])) {
            $field['note'] = (string) $cfg['notice'];
        }
        if (isset($cfg['default'])) {
            $field['default'] = $cfg['default'];
        }
        if (isset($cfg['sortOrder'])) {
            $field['position'] = (int) $cfg['sortOrder'];
        }

        return $field;
    }

    /**
     * Extract validation rule names from the assembled config tree.
     *
     * Source XML `<rule name="X" xsi:type="boolean">true</rule>` becomes
     * `['validation' => ['required-entry' => true]]` in the assembled config.
     * Forwarding all keys whose value is truthy preserves the spec semantics.
     *
     * @param array<string, mixed> $config
     * @return array<string, bool>
     */
    /**
     * Magento's validation rules, expressed as the rules Nebula validates.
     *
     * Nebula validates required, number, integer, digits, min, max, minLength, maxLength,
     * email and pattern on the server and in the Alpine field. Magento names its own differently and has
     * many with no Nebula equivalent, so those are dropped rather than forwarded into a definition
     * that Nebula's schema forbids and its validator would ignore.
     *
     * @param array<string, mixed> $config
     * @return array<string, bool|int|float|string>
     */
    protected function mapValidation(array $config): array
    {
        $rules = [];
        foreach ($this->formattedValidation($config) as $name => $param) {
            $mapped = $this->ruleFor((string) $name, $param);
            if ($mapped !== null) {
                $rules = array_merge($rules, $mapped);
            }
        }

        return $rules;
    }

    /**
     * One Magento rule as the Nebula rule it becomes, or null when Nebula cannot express it.
     *
     * The mapping sits in one method so that the mapper and the report below cannot disagree: a rule
     * the report calls lost is exactly a rule the mapper did not carry.
     *
     * @param mixed $param
     * @return array<string, bool|int|float|string>|null
     */
    private function ruleFor(string $name, mixed $param): ?array
    {
        return match ($name) {
            'required-entry', 'required' => ['required' => true],
            'validate-email' => ['email' => true],
            'validate-number', 'number' => ['number' => true],
            'validate-digits' => ['digits' => true],
            'integer' => ['integer' => true],
            'max_text_length', 'maxLength' => ['maxLength' => (int) $param],
            'min_text_length', 'minLength' => ['minLength' => (int) $param],
            'less_than_equals_to', 'max' => ['max' => $this->numeric($param)],
            'greater_than_equals_to', 'min' => ['min' => $this->numeric($param)],
            default => null,
        };
    }

    /**
     * Say which rules the field lost on the way across.
     *
     * Dropping a rule Nebula cannot express is right; dropping it in silence is not, because the
     * bridged form then checks less than the stock one did and nothing anywhere says so — the
     * integrator finds out when bad data reaches the database. One line per field, written while the
     * definition is built, so it appears once per component conversion.
     *
     * @param array<string, mixed> $config
     */
    private function reportDroppedValidation(NodeContext $node, array $config): void
    {
        if ($this->logger === null) {
            return;
        }
        $dropped = [];
        foreach ($this->formattedValidation($config) as $name => $param) {
            if ($this->ruleFor((string) $name, $param) === null) {
                $dropped[] = (string) $name;
            }
        }
        if ($dropped === []) {
            return;
        }
        $this->logger->warning(
            'NebulaUiBridge: dropped validation Nebula cannot express',
            ['field' => $node->name, 'path' => $node->path, 'rules' => $dropped]
        );
    }

    /**
     * @param mixed $param
     * @return int|float|string
     */
    private function numeric(mixed $param): int|float|string
    {
        return is_numeric($param) ? $param + 0 : (string) $param;
    }

    /**
     * Magento's rules as declared, minus the ones switched off.
     *
     * @param array<string, mixed> $config
     * @return array<string, mixed> rule name => parameter
     */
    protected function formattedValidation(array $config): array
    {
        $validation = $config['validation'] ?? [];
        if (!is_array($validation)) {
            return [];
        }
        $rules = [];
        foreach ($validation as $name => $value) {
            if ($value === false || $value === null || $value === '') {
                continue;
            }
            $rules[(string) $name] = $value;
        }
        return $rules;
    }

    /**
     * Flatten the assembled `options` array into the simple value/label pairs
     * Nebula expects. Empty when the field has no inline options (the dynamic
     * option-source FQCN case is wired separately via OptionSourceExtractor).
     *
     * @param array<string, mixed> $config
     * @return list<array{value: mixed, label: mixed}>
     */
    protected function flattenOptions(array $config): array
    {
        $opts = $config['options'] ?? [];
        if (!is_array($opts)) {
            return [];
        }
        $out = [];
        foreach ($opts as $opt) {
            if (is_array($opt) && array_key_exists('value', $opt) && array_key_exists('label', $opt)) {
                $out[] = ['value' => $opt['value'], 'label' => (string) $opt['label']];
            }
        }
        return $out;
    }
}
