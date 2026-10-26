<?php

declare(strict_types=1);

namespace Nebula\UiTransformer\Model\Transform;

abstract class AbstractTransformer
{
    protected function queryString(\DOMXPath $xpath, string $expression, ?\DOMNode $contextNode = null): string
    {
        $value = $xpath->evaluate('string(' . $expression . ')', $contextNode);

        return is_string($value) ? trim($value) : '';
    }

    /**
     * @return \DOMElement[]
     */
    protected function directChildElements(\DOMNode $node, ?string $localName = null): array
    {
        $elements = [];

        foreach ($node->childNodes as $childNode) {
            if (!$childNode instanceof \DOMElement) {
                continue;
            }

            if ($localName !== null && $childNode->localName !== $localName) {
                continue;
            }

            $elements[] = $childNode;
        }

        return $elements;
    }

    protected function isTruthy(string $value): bool
    {
        return in_array(strtolower(trim($value)), ['1', 'true', 'yes'], true);
    }

    protected function humanize(string $value): string
    {
        $value = str_replace(['_', '-'], ' ', $value);
        $value = preg_replace('/\s+/', ' ', $value) ?: $value;

        return ucwords(trim($value));
    }

    protected function deriveBackUrl(string $saveUrl): string
    {
        if ($saveUrl === '') {
            return '*/*/';
        }

        $parts = explode('/', $saveUrl);
        $parts[count($parts) - 1] = 'index';

        return implode('/', $parts);
    }

    /**
     * @param list<string> $warnings
     * @return array<string, mixed>
     */
    protected function mapValidationRules(\DOMXPath $xpath, \DOMNode $fieldNode, array &$warnings): array
    {
        $validation = [];

        $ruleNodes = $xpath->query(".//*[local-name()='validation']/*[local-name()='rule']", $fieldNode);
        if (!$ruleNodes instanceof \DOMNodeList) {
            return $validation;
        }

        foreach ($ruleNodes as $ruleNode) {
            if (!$ruleNode instanceof \DOMElement) {
                continue;
            }

            $name = $ruleNode->getAttribute('name');
            $value = trim($ruleNode->textContent);

            switch ($name) {
                case 'required-entry':
                    if ($this->isTruthy($value)) {
                        $validation['required'] = true;
                    }
                    break;

                case 'validate-email':
                    if ($this->isTruthy($value)) {
                        $validation['email'] = true;
                    }
                    break;

                case 'min_text_length':
                    $validation['minLength'] = (int) $value;
                    break;

                case 'max_text_length':
                    $validation['maxLength'] = (int) $value;
                    break;

                case 'min':
                    $validation['min'] = is_numeric($value) ? (float) $value : $value;
                    break;

                case 'max':
                    $validation['max'] = is_numeric($value) ? (float) $value : $value;
                    break;

                default:
                    $warnings[] = sprintf('Validation rule "%s" requires manual review.', $name);
                    break;
            }
        }

        return $validation;
    }

    protected function isLikelyEavForm(string $componentName, string $submitUrl): bool
    {
        if (str_contains($submitUrl, 'catalog/product/save') || str_contains($submitUrl, 'catalog/category/save')) {
            return true;
        }

        return in_array($componentName, ['product_form', 'category_form', 'new_category_form'], true);
    }
}
