<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Renderer;

use Magento\Framework\Escaper;
use Magento\Framework\ObjectManagerInterface;
use Psr\Log\LoggerInterface;
use Nebula\Component\Api\V1\ColumnRendererInterface;

/**
 * Renders a cell whose value the UI Component's own column class computes in PHP.
 *
 * Magento's Store column turns store ids into store names, StatusText a status id into its label,
 * Address an address array into lines. Nebula has no equivalent for any of them, so a bridged grid
 * printed what the database held: Store View read "0". The converter carries the column class on
 * the definition and this renderer asks that class for the cell, through the same
 * `prepareDataSource()` Magento's own grid calls.
 *
 * Registered for the `magento_column` type in the bridge's global di.xml. A module that wants its
 * own presentation for one of these columns registers a renderer for its own type instead, and a
 * module whose column returns markup adds its class to `markupColumnClasses` there.
 */
class MagentoColumnRenderer implements ColumnRendererInterface
{
    /** @var array<string, object|false> built column instances, false when the class cannot be built */
    private array $columns = [];

    /**
     * @param \Magento\Framework\ObjectManagerInterface $objectManager
     * @param \Magento\Framework\Escaper $escaper
     * @param \Psr\Log\LoggerInterface $logger
     * @param list<string> $markupColumnClasses classes whose output is markup they escaped themselves
     */
    public function __construct(
        // nebula:allow-object-manager bridge-column-class-dispatch — the class name comes from the
        // component's own XML, read at transform time, and is instantiated to harvest the value
        // Magento would have rendered. Mirrors what ActionsRenderer does for row actions.
        private readonly ObjectManagerInterface $objectManager,
        private readonly Escaper $escaper,
        private readonly LoggerInterface $logger,
        private readonly array $markupColumnClasses = []
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getComponentName(): string
    {
        return 'nebulaColumn_magento_column';
    }

    /**
     * No template: the cell is whatever the Magento column produced.
     *
     * @inheritDoc
     */
    public function getTemplate(): string
    {
        return '';
    }

    /**
     * @inheritDoc
     */
    public function render(array $column, string $key, array $item): string
    {
        $class = (string) ($column['_magentoColumnClass'] ?? '');
        if ($class === '') {
            return $this->fallback($item, $key);
        }

        $value = $this->computeValue($class, $column, $key, $item);
        // Magento answers in Phrases as often as in strings: Store returns __('All Store Views') and
        // StatusText the option text as a Phrase. An array, on the other hand, is not a cell.
        if (!is_scalar($value) && !$value instanceof \Stringable) {
            return $this->fallback($item, $key);
        }

        $value = (string) $value;

        return in_array($class, $this->markupColumnClasses, true)
            ? $value
            : $this->escaper->escapeHtml($value);
    }

    /**
     * Ask the Magento column for this row's value, or null when it cannot answer.
     *
     * @param string $class
     * @param array<string, mixed> $column
     * @param string $key
     * @param array<string, mixed> $item
     * @return mixed
     */
    private function computeValue(string $class, array $column, string $key, array $item): mixed
    {
        $instance = $this->build($class, $column, $key);
        if ($instance === false || !method_exists($instance, 'prepareDataSource')) {
            return null;
        }

        try {
            $prepared = $instance->prepareDataSource(['data' => ['items' => [$item]]]);
        } catch (\Throwable $e) {
            $this->logger->error(
                'NebulaUiBridge column: prepareDataSource failed for ' . $class . ': ' . $e->getMessage()
            );

            return null;
        }

        return $prepared['data']['items'][0][$key] ?? null;
    }

    /**
     * Build the column class once and keep it: a page renders many rows, and several columns can
     * come from the same class.
     *
     * @param string $class
     * @param array<string, mixed> $column
     * @param string $key
     * @return object|false
     */
    private function build(string $class, array $column, string $key): object|false
    {
        $instanceKey = hash('sha256', serialize([$class, $key, $column]));
        if (array_key_exists($instanceKey, $this->columns)) {
            return $this->columns[$instanceKey];
        }

        try {
            return $this->columns[$instanceKey] = $this->objectManager->create($class, [
                'data' => [
                    'name' => $key,
                    'indexField' => (string) ($column['_indexField'] ?? 'id'),
                ],
            ]);
        } catch (\Throwable $e) {
            $this->logger->error(
                'NebulaUiBridge column: could not instantiate ' . $class . ': ' . $e->getMessage()
            );

            return $this->columns[$instanceKey] = false;
        }
    }

    /**
     * What the row itself holds under the key, escaped.
     *
     * @param array<string, mixed> $item
     * @param string $key
     * @return string
     */
    private function fallback(array $item, string $key): string
    {
        $value = $item[$key] ?? '';

        return $this->escaper->escapeHtml(is_scalar($value) ? (string) $value : '');
    }
}
