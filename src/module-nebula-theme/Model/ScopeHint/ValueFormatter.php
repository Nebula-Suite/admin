<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\ScopeHint;

use Magento\Config\Model\Config\Backend\Encrypted;
use Magento\Config\Model\Config\Structure\Element\Field;

/**
 * Turns a stored config value into the short plain text the scope hint shows.
 *
 * Select fields show their option label, secrets show a mask, structured values a placeholder,
 * and long text is cut. The result is not escaped; the template escapes it.
 */
class ValueFormatter
{
    private const MASK = '●●●●●●';
    private const MAX_LENGTH = 120;

    /** @var array<string, array<int|string, mixed>> field path => options */
    private array $options = [];

    /**
     * @param mixed $value The stored or effective value
     * @param Field|null $field The config field, for its type and options
     * @return string Plain text, empty for an empty value
     */
    public function format(mixed $value, ?Field $field): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        if (is_array($value) || (is_object($value) && !method_exists($value, '__toString'))) {
            return (string) __('(complex value)');
        }
        $value = (string) $value;
        $type = $field?->getType();
        if ($type === 'password' || $type === 'obscure' || $this->isEncrypted($field)) {
            return self::MASK;
        }
        if ($field !== null && $field->hasOptions()) {
            $parts = $type === 'multiselect' ? explode(',', $value) : [$value];
            $value = implode(', ', array_map(fn (string $part): string => $this->label($field, trim($part)), $parts));
        }
        $text = trim((string) preg_replace('/\s+/u', ' ', strip_tags($value)));

        return mb_strlen($text) > self::MAX_LENGTH ? mb_substr($text, 0, self::MAX_LENGTH - 1) . '…' : $text;
    }

    /**
     * Whether the field stores its value encrypted, whatever its frontend type.
     */
    private function isEncrypted(?Field $field): bool
    {
        $backend = $field?->getAttribute('backend_model');

        return is_string($backend) && is_a($backend, Encrypted::class, true);
    }

    /**
     * The option label for one value, or the value itself when no option matches.
     */
    private function label(Field $field, string $value): string
    {
        $path = $field->getPath();
        if (!isset($this->options[$path])) {
            try {
                $this->options[$path] = (array) $field->getOptions();
            } catch (\Throwable) {
                $this->options[$path] = [];
            }
        }

        return $this->match($this->options[$path], $value) ?? $value;
    }

    /**
     * Find a label in a flat or grouped option list.
     *
     * @param array<int|string, mixed> $options
     */
    private function match(array $options, string $value): ?string
    {
        foreach ($options as $key => $option) {
            if (!is_array($option)) {
                if ((string) $key === $value) {
                    return (string) $option;
                }
                continue;
            }
            if (!array_key_exists('value', $option)) {
                continue;
            }
            if (is_array($option['value'])) {
                $label = $this->match($option['value'], $value);
                if ($label !== null) {
                    return $label;
                }
            } elseif ((string) $option['value'] === $value) {
                return (string) ($option['label'] ?? $value);
            }
        }

        return null;
    }
}
