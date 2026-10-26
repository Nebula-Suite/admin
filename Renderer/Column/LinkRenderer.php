<?php

declare(strict_types=1);

namespace Nebula\Grid\Renderer\Column;

class LinkRenderer extends AbstractColumnRenderer
{
    public function getComponentName(): string
    {
        return 'nebulaColumn_link';
    }

    public function getTemplate(): string
    {
        return 'Nebula_Grid::column/link.phtml';
    }

    protected function toViewData(array $column, string $key, array $item): array
    {
        return [
            'column' => $column,
            'key' => $key,
            'item' => $item,
            'value' => $item[$key] ?? null,
            'href' => $this->resolveHref((string) ($column['href'] ?? '#'), $item),
        ];
    }

    /**
     * An `href` that names an admin route is built through the URL builder, the
     * way `actions` already does — an admin URL without its secret key silently
     * redirects to the dashboard, so a link column that only interpolated was a
     * link column that could not reach the admin. Anything already absolute, or
     * a bare anchor, is passed through untouched.
     *
     * @param array<string, mixed> $item
     */
    private function resolveHref(string $template, array $item): string
    {
        $href = $this->interpolate($template, $item);

        if ($href === '' || $href === '#' || preg_match('#^([a-z][a-z0-9+.-]*:|//|/|\#)#i', $href)) {
            return $href;
        }

        return $this->urlBuilder->getUrl($href);
    }
}
