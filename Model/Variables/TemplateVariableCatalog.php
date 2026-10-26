<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Model\Variables;

/**
 * Parses a template's own declared `@vars` catalog
 * (`email_template.orig_template_variables` — the JSON Magento writes from the
 * `<!--@vars {...} @-->` block at the top of a template file) into the
 * `{code,label,group}` shape the builder's variable picker AND the conditional
 * `when` autocomplete consume, so both light up with the REAL per-template
 * variables (booleans included, e.g. `order_data.is_not_virtual`).
 *
 * This deliberately mirrors {@see \Nebula\EmailTemplateEditor\Model\Vars\SampleDataProvider}'s
 * own catalog parse but with ONE key difference: it KEEPS method-call / `this.*`
 * codes (e.g. `this.getUrl(...)`, `store.getFrontendName()`). SampleDataProvider
 * drops those because a flat sample-data array can't fake a live object graph —
 * but here they are valuable: the `when` field's condition accepts method-call
 * expressions (`order.getIsNotVirtual()`), so surfacing them as suggestions is
 * exactly right. Only `layout`/`block` directives are dropped (they aren't
 * variables an author references by code).
 */
class TemplateVariableCatalog
{
    /**
     * @return array<int, array{code: string, label: string, group: string}>
     */
    public function parse(?string $origVarsJson): array
    {
        if ($origVarsJson === null || $origVarsJson === '') {
            return [];
        }

        $decoded = json_decode($origVarsJson, true);
        if (!is_array($decoded)) {
            return [];
        }

        $byCode = [];
        foreach ($decoded as $directive => $label) {
            if (!is_string($directive) || !str_starts_with($directive, 'var ')) {
                // Keep only `var …` directives; drop `layout …` / `block …` etc.
                continue;
            }

            // Strip any `|raw` / `|escape` / `|nl2br` filter suffix — the code is
            // the bare variable path/expression that precedes the first pipe.
            $code = trim(explode('|', substr($directive, 4), 2)[0]);
            if ($code === '') {
                continue;
            }

            $byCode[$code] = [
                'code' => $code,
                'label' => is_string($label) && $label !== '' ? $label : $code,
                'group' => $this->group($code),
            ];
        }

        return array_values($byCode);
    }

    /**
     * Merges an entity-type baseline catalog ({@see VariableProvider::forEntityType()})
     * with a template's own declared `@vars` ({@see parse()}), deduped by `code`.
     *
     * Collision rule (baseline order preserved, declared codes appended):
     *  - baseline entries keep their input order;
     *  - a declared code NOT in the baseline is appended AFTER all baseline entries;
     *  - a code present in BOTH keeps the baseline entry (so its curated `group`
     *    survives) but takes the DECLARED `label` — the template author's own
     *    wording wins over the baseline's generic label.
     *
     * @param array<int, array{code: string, label: string, group: string}> $baseline
     * @param array<int, array{code: string, label: string, group: string}> $declared
     * @return array<int, array{code: string, label: string, group: string}>
     */
    public function merge(array $baseline, array $declared): array
    {
        $byCode = [];
        foreach ($baseline as $variable) {
            $byCode[$variable['code']] = $variable;
        }
        foreach ($declared as $variable) {
            if (isset($byCode[$variable['code']])) {
                $byCode[$variable['code']]['label'] = $variable['label'];
                continue;
            }
            $byCode[$variable['code']] = $variable;
        }

        return array_values($byCode);
    }

    /**
     * A group label from a variable code's first path segment, so the picker can
     * bucket related variables. Method calls and bare/unknown codes fall through
     * to 'Template'.
     */
    private function group(string $code): string
    {
        // First path segment: everything before the first `.`, `(`, `[` or space.
        $first = strtolower((string) (preg_split('/[.(\[\s]/', $code, 2)[0] ?? ''));

        return match (true) {
            $first === 'order', $first === 'order_data' => 'Order',
            $first === 'customer' => 'Customer',
            str_starts_with($first, 'store') => 'Store',
            $first === 'invoice' => 'Invoice',
            $first === 'shipment' => 'Shipment',
            $first === 'creditmemo' => 'Credit Memo',
            default => 'Template',
        };
    }
}
