<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Model;

/**
 * The schema.org graph for a landing page: where it sits, and which products it lists.
 *
 * Plain names and URLs in, plain arrays out, so the graph can be tested without a store and the
 * view model stays the only place that knows where those values come from.
 */
class StructuredData
{
    /**
     * BreadcrumbList from the store home through the hub, if any, to the page.
     *
     * @param array<int, array{name: string, url: string}> $trail in order, home first
     * @return array<string, mixed>
     */
    public function breadcrumbs(array $trail): array
    {
        $items = [];
        foreach (array_values($trail) as $index => $crumb) {
            $items[] = [
                '@type' => 'ListItem',
                'position' => $index + 1,
                'name' => $crumb['name'],
                'item' => $crumb['url'],
            ];
        }

        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => $items,
        ];
    }

    /**
     * ItemList of the products the page shows, in the order it shows them, or null for none.
     *
     * Each item is a URL and a name only. That is Google's summary page shape: the product detail
     * page carries the full Product markup, and repeating offers here would be a second copy of the
     * price that can drift from the first.
     *
     * @param array<int, array{name: string, url: string}> $products
     * @return array<string, mixed>|null
     */
    public function itemList(string $name, array $products): ?array
    {
        if ($products === []) {
            return null;
        }

        $items = [];
        foreach (array_values($products) as $index => $product) {
            $items[] = [
                '@type' => 'ListItem',
                'position' => $index + 1,
                'url' => $product['url'],
                'name' => $product['name'],
            ];
        }

        return [
            '@context' => 'https://schema.org',
            '@type' => 'ItemList',
            'name' => $name,
            'numberOfItems' => count($items),
            'itemListElement' => $items,
        ];
    }

    /**
     * The graphs as one script body, safe to print inside a script element.
     *
     * @param array<int, array<string, mixed>|null> $graphs
     */
    public function toJson(array $graphs): string
    {
        $graphs = array_values(array_filter($graphs));
        if ($graphs === []) {
            return '';
        }

        // JSON_HEX_TAG turns "<" into <, so a product named "</script>" cannot end the element.
        return (string) json_encode(
            count($graphs) === 1 ? $graphs[0] : $graphs,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
    }
}
