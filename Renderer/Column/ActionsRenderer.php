<?php

declare(strict_types=1);

namespace Nebula\Grid\Renderer\Column;

use Magento\Framework\Escaper;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\LayoutInterface;
use Psr\Log\LoggerInterface;
use Nebula\Component\Model\PhtmlRenderer;

class ActionsRenderer extends AbstractColumnRenderer
{
    /** @var array<string, object|false> instance cache, false on construction failure */
    private array $columnInstances = [];

    public function __construct(
        Escaper $escaper,
        UrlInterface $urlBuilder,
        LayoutInterface $layout,
        PhtmlRenderer $phtmlRenderer,
        // nebula:allow-object-manager dynamic-actions-column-dispatch — actions
        // FQCN comes from the bridge-converted listing JSON; we instantiate the
        // class to harvest per-row URLs Magento computes in PHP. Necessary to
        // mirror the action URLs of 3rd-party UI components without per-module
        // bridge config.
        private readonly ObjectManagerInterface $objectManager,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($escaper, $urlBuilder, $layout, $phtmlRenderer);
    }

    public function getComponentName(): string
    {
        return 'nebulaColumn_actions';
    }

    public function getTemplate(): string
    {
        return 'Nebula_Grid::column/actions.phtml';
    }

    protected function toViewData(array $column, string $key, array $item): array
    {
        $actions = [];

        // Path 1 — explicit actions array (XML carried inline editUrlPath /
        // deleteUrlPath / viewUrlPath).
        foreach ($column['actions'] ?? [] as $actionId => $action) {
            if (!$this->appliesToRow($action['when'] ?? null, $item)) {
                continue;
            }
            $rawUrl = (string) ($action['url'] ?? '#');
            $interpolated = $this->interpolate($rawUrl, $item);
            $method = strtolower((string) ($action['method'] ?? 'get'));
            $actions[] = [
                'label' => (string) ($action['label'] ?? ''),
                'kind' => $this->actionKind($actionId, $action),
                'url' => $this->urlBuilder->getUrl($interpolated),
                'method' => $method === 'post' ? 'post' : 'get',
                'confirm' => isset($action['confirm']) ? (string) $action['confirm'] : null,
            ];
        }

        // Path 2 — fallback to the Magento actions column class. Most listings
        // (Cms, Multiblog, etc.) compute URLs in PHP, so XML carries only the
        // FQCN. Bridge passes the FQCN through; we invoke prepareDataSource()
        // per row and convert the resulting actions map.
        $magentoClass = (string) ($column['_magentoColumnClass'] ?? '');
        if ($actions === [] && $magentoClass !== '') {
            $actionsKey = (string) ($column['_actionsKey'] ?? 'actions');
            $indexField = (string) ($column['_indexField'] ?? 'id');
            $extracted = $this->invokeMagentoColumn($magentoClass, $actionsKey, $indexField, $item);
            foreach ($extracted as $actionId => $entry) {
                if (!is_array($entry) || ($entry['hidden'] ?? false) === true) {
                    continue;
                }
                $actions[] = [
                    'label' => $this->fillRowPlaceholders((string) ($entry['label'] ?? ''), $item),
                    'kind' => $this->actionKind($actionId, $entry),
                    'url' => (string) ($entry['href'] ?? '#'),
                    'method' => empty($entry['post']) ? 'get' : 'post',
                    'confirm' => $this->confirmMessage($entry['confirm'] ?? null, $item),
                ];
            }
        }

        return [
            'column' => $column,
            'key' => $key,
            'item' => $item,
            'actions' => $actions,
        ];
    }

    /**
     * Whether an action's `when` condition lets it show on this row. No condition shows it.
     * A malformed condition hides the action: a button that should not be there is the worse miss.
     *
     * @param mixed $when
     * @param array<string, mixed> $item
     * @return bool
     */
    private function appliesToRow(mixed $when, array $item): bool
    {
        if ($when === null) {
            return true;
        }
        $field = is_array($when) ? ($when['field'] ?? null) : null;
        if (!is_string($field) || $field === '') {
            return false;
        }
        $cell = $item[$field] ?? '';
        $value = is_scalar($cell) ? $this->comparable($cell) : '';
        foreach (['in' => true, 'notIn' => false] as $key => $showsOnMatch) {
            if (isset($when[$key]) && is_array($when[$key])) {
                $listed = array_map($this->comparable(...), array_filter($when[$key], 'is_scalar'));

                return in_array($value, $listed, true) === $showsOnMatch;
            }
        }

        return false;
    }

    /**
     * @param bool|float|int|string $value
     * @return string
     */
    private function comparable(bool|float|int|string $value): string
    {
        return is_bool($value) ? ($value ? '1' : '0') : (string) $value;
    }

    /**
     * Native definitions carry the untranslated label; Magento action maps
     * retain edit/view keys even when their labels have already been translated.
     *
     * @param array<string, mixed> $action
     * @return 'edit'|'view'|'other'
     */
    private function actionKind(int|string $actionId, array $action): string
    {
        if ($actionId === 'edit' || $actionId === 'view') {
            return $actionId;
        }

        return match (strtolower(trim((string) ($action['label'] ?? '')))) {
            'edit' => 'edit',
            'view' => 'view',
            default => 'other',
        };
    }

    /**
     * Build (and memoise) the Magento actions column instance, then run its
     * prepareDataSource against a single-row dataSource and return the array
     * of action entries Magento attaches under $actionsKey.
     *
     * @param array<string, mixed> $item
     * @return array<int|string, mixed>
     */
    private function invokeMagentoColumn(string $class, string $actionsKey, string $indexField, array $item): array
    {
        $instanceKey = hash('sha256', serialize([$class, $actionsKey, $indexField]));
        $instance = $this->columnInstances[$instanceKey] ?? null;
        if ($instance === null) {
            try {
                $instance = $this->objectManager->create($class, [
                    'data' => [
                        'name' => $actionsKey,
                        'indexField' => $indexField,
                    ],
                ]);
            } catch (\Throwable $e) {
                $this->logger->error(
                    'NebulaGrid actions: could not instantiate ' . $class . ': ' . $e->getMessage()
                );
                $this->columnInstances[$instanceKey] = false;
                return [];
            }
            $this->columnInstances[$instanceKey] = $instance;
        }
        if ($instance === false) {
            return [];
        }
        if (!\method_exists($instance, 'prepareDataSource')) {
            return [];
        }
        try {
            $dataSource = ['data' => ['items' => [$item]]];
            $result = $instance->prepareDataSource($dataSource);
            $enriched = $result['data']['items'][0] ?? [];
            $cell = $enriched[$actionsKey] ?? [];
            return is_array($cell) ? $cell : [];
        } catch (\Throwable $e) {
            $this->logger->error(
                'NebulaGrid actions: prepareDataSource failed for ' . $class . ': ' . $e->getMessage()
            );
            return [];
        }
    }

    /**
     * The one string `actions.phtml` asks with.
     *
     * Magento's actions column keeps a confirmation as `{title, message}`: the message is the
     * question, the title the fallback. Row placeholders in it are filled from the row.
     *
     * @param mixed $confirm
     * @param array<string, mixed> $item
     * @return string|null
     */
    private function confirmMessage(mixed $confirm, array $item): ?string
    {
        $text = is_array($confirm)
            ? ($this->text($confirm['message'] ?? null) ?? $this->text($confirm['title'] ?? null))
            : $this->text($confirm);

        return $text === null ? null : $this->fillRowPlaceholders($text, $item);
    }

    /**
     * A non-empty string from a string, a Phrase or a scalar; null otherwise.
     *
     * @param mixed $value
     * @return string|null
     */
    private function text(mixed $value): ?string
    {
        if (!is_scalar($value) && !$value instanceof \Stringable) {
            return null;
        }
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /**
     * Fill `${ $.$data.<field> }`, the row placeholder Magento's Knockout actions template resolves.
     *
     * @param string $text
     * @param array<string, mixed> $item
     * @return string
     */
    private function fillRowPlaceholders(string $text, array $item): string
    {
        return (string) preg_replace_callback(
            '/\$\{\s*\$\.\$data\.([A-Za-z0-9_]+)\s*\}/',
            static fn (array $match): string => is_scalar($item[$match[1]] ?? null) ? (string) $item[$match[1]] : '',
            $text
        );
    }
}
