<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Model\Vars;

/**
 * Synthesizes never-blank sample preview vars for a template: baseline
 * presets for the six known transactional entity types, topped up with
 * plausible values parsed from the template's own `@vars` catalog
 * (`orig_template_variables`) so a brand-new template (or one with no
 * record to preview) still renders with realistic-looking content instead
 * of empty directives.
 */
class SampleDataProvider
{
    /**
     * @param array<string, mixed> $template Expects `origTemplateVariables`
     *     (or `orig_template_variables`) — the raw `@vars` JSON catalog — and
     *     optionally `entityType` (or `entity_type`) to select known presets.
     * @return array<string, mixed>
     */
    public function provide(array $template): array
    {
        $entityType = (string) ($template['entityType'] ?? $template['entity_type'] ?? '');
        $vars = $this->presets($entityType);

        foreach ($this->parseCatalog($template) as $path => $label) {
            if ($this->hasPath($vars, $path)) {
                // A known preset already covers this path with a better value.
                continue;
            }
            $this->setPath($vars, $path, $this->sampleValue($path, $label));
        }

        return $vars;
    }

    /**
     * Parses the `<!--@vars {...} @-->` JSON catalog into `[dotted.path => label]`,
     * keeping only plain `var x.y.z` directives. Method-call / `this.*` /
     * `layout` / `block` catalog entries are skipped: they need a real object
     * graph a flat sample array can't fake.
     *
     * @param array<string, mixed> $template
     * @return array<string, string>
     */
    private function parseCatalog(array $template): array
    {
        $raw = $template['origTemplateVariables'] ?? $template['orig_template_variables'] ?? null;

        if (is_array($raw)) {
            $catalog = $raw;
        } elseif (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            $catalog = is_array($decoded) ? $decoded : [];
        } else {
            $catalog = [];
        }

        $paths = [];
        foreach ($catalog as $directive => $label) {
            if (!is_string($directive) || !str_starts_with($directive, 'var ')) {
                continue;
            }

            $path = trim(explode('|', substr($directive, 4), 2)[0]);
            if ($path === '' || str_starts_with($path, 'this.') || str_contains($path, '(')) {
                continue;
            }

            $paths[$path] = is_string($label) ? $label : $path;
        }

        return $paths;
    }

    /**
     * @param array<string, mixed> $vars
     */
    private function hasPath(array $vars, string $path): bool
    {
        $cursor = $vars;
        foreach (explode('.', $path) as $segment) {
            if (!is_array($cursor) || !array_key_exists($segment, $cursor)) {
                return false;
            }
            $cursor = $cursor[$segment];
        }

        return true;
    }

    /**
     * Sets `$vars[$a][$b][...] = $value` for a dotted path, creating the
     * intermediate arrays as needed.
     *
     * @param array<string, mixed> $vars
     */
    private function setPath(array &$vars, string $path, mixed $value): void
    {
        $segments = explode('.', $path);
        $last = array_key_last($segments);
        $cursor = &$vars;
        foreach ($segments as $i => $segment) {
            if ($i === $last) {
                $cursor[$segment] = $value;
                break;
            }
            if (!isset($cursor[$segment]) || !is_array($cursor[$segment])) {
                $cursor[$segment] = [];
            }
            $cursor = &$cursor[$segment];
        }
    }

    /**
     * A heuristic, never-empty sample value for one leaf, based on its key
     * name and the catalog's human label.
     */
    private function sampleValue(string $path, string $label): mixed
    {
        $segments = explode('.', $path);
        $leaf = strtolower((string) end($segments));
        $haystack = $leaf . ' ' . strtolower($label);

        return match (true) {
            str_contains($haystack, 'email') => 'jane.doe@example.com',
            str_contains($haystack, 'phone') => '+1 555-0100',
            str_contains($haystack, 'token') => 'sample-token',
            str_contains($haystack, 'name') => 'Jane Doe',
            str_contains($haystack, 'url') => '#',
            str_ends_with($leaf, '_id') || $leaf === 'id' => '100000001',
            str_contains($haystack, 'total') || str_contains($haystack, 'amount') || str_contains($haystack, 'price') => '$49.99',
            str_contains($haystack, 'address') => "Jane Doe\n123 Main Street\nSpringfield, IL 62701\nUnited States",
            str_contains($haystack, 'comment') || str_contains($haystack, 'note') => '',
            str_contains($haystack, 'date') || str_ends_with($leaf, '_at') => date('M j, Y'),
            str_starts_with($leaf, 'is_') || str_starts_with($leaf, 'has_') => true,
            $label !== '' => $label,
            default => ucwords(str_replace('_', ' ', $leaf)),
        };
    }

    /**
     * Guaranteed-present baseline per known entity type, so a preview is
     * never blank even before any `@vars` entry has been parsed.
     *
     * @return array<string, mixed>
     */
    private function presets(string $entityType): array
    {
        $generic = [
            'store_name' => 'Demo Store',
            'store_email' => 'sales@example.com',
            'store_phone' => '+1 555-0100',
            'customer_name' => 'Jane Doe',
            'back_url' => '',
        ];

        $order = [
            'order' => [
                'increment_id' => '100000001',
                'customer_name' => 'Jane Doe',
                'shipping_description' => 'Flat Rate - Fixed',
            ],
            'order_data' => [
                'customer_name' => 'Jane Doe',
                'is_not_virtual' => true,
                'email_customer_note' => '',
                'frontend_status_label' => 'Processing',
            ],
            'formattedBillingAddress' => "Jane Doe\n123 Main Street\nSpringfield, IL 62701\nUnited States\nT: +1 555-0100",
            'formattedShippingAddress' => "Jane Doe\n123 Main Street\nSpringfield, IL 62701\nUnited States\nT: +1 555-0100",
            'payment_html' => '<p>Check / Money order</p>',
            'comment' => '',
        ];

        $customer = [
            'customer' => [
                'id' => '1',
                'name' => 'Jane Doe',
                'email' => 'jane.doe@example.com',
                'firstname' => 'Jane',
                'lastname' => 'Doe',
                'rp_token' => 'sample-token',
                'confirmation' => null,
            ],
        ];

        return match ($entityType) {
            'order' => array_replace_recursive($generic, $order),
            'invoice' => array_replace_recursive($generic, $order, [
                'invoice' => ['increment_id' => '100000001-0001'],
            ]),
            'shipment' => array_replace_recursive($generic, $order, [
                'shipment' => ['increment_id' => '100000001-0001'],
            ]),
            'creditmemo' => array_replace_recursive($generic, $order, [
                'creditmemo' => ['increment_id' => '100000001-0001'],
            ]),
            'customer_account_new', 'customer_password_reset' => array_replace_recursive($generic, $customer),
            default => $generic,
        };
    }
}
