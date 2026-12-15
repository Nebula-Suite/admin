<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Model\Template;

class TemplateRenderer
{
    /**
     * @param array<string, mixed> $context
     */
    public function render(string $template, array $context): string
    {
        $output = $this->renderEach($template, $context);
        $output = $this->renderIf($output, $context);
        return $this->renderScalars($output, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function renderEach(string $template, array $context): string
    {
        return preg_replace_callback(
            '/\{\{#each (\w+)\}\}(.*?)\{\{\/each\}\}/s',
            function (array $m) use ($context): string {
                $items = $context[$m[1]] ?? [];
                if (!is_array($items)) {
                    return '';
                }
                $rendered = '';
                foreach ($items as $item) {
                    $childContext = array_merge($context, is_array($item) ? $item : []);
                    $body = $this->renderIf($m[2], $childContext);
                    $rendered .= $this->renderScalars($body, $childContext);
                }
                return $rendered;
            },
            $template
        );
    }

    /**
     * @param array<string, mixed> $context
     */
    private function renderIf(string $template, array $context): string
    {
        return preg_replace_callback(
            '/\{\{#if (\w+)\}\}(.*?)\{\{\/if\}\}/s',
            static fn (array $m): string => !empty($context[$m[1]]) ? $m[2] : '',
            $template
        );
    }

    /**
     * @param array<string, mixed> $context
     */
    private function renderScalars(string $template, array $context): string
    {
        return preg_replace_callback(
            '/\{\{(\w+)\}\}/',
            static function (array $m) use ($context): string {
                $value = $context[$m[1]] ?? '';
                return is_scalar($value) ? (string) $value : '';
            },
            $template
        );
    }
}
