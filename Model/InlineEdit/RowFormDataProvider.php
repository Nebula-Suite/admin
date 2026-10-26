<?php

declare(strict_types=1);

namespace Nebula\Grid\Model\InlineEdit;

use Psr\Log\LoggerInterface;
use Nebula\Component\Api\V1\FormDataProviderInterface;

/**
 * Loads one grid row for the quick-edit drawer.
 *
 * The drawer's synthetic form definition names this provider
 * ({@see QuickEditDefinitionBuilder::PROVIDER_ALIAS}) and passes the grid's
 * declared repository through `dataSource.config.repository`, so one provider
 * serves every editable grid rather than one per entity.
 *
 * It reads through {@see DefaultScopeRunner} for the same reason {@see RowEditor}
 * writes through it: in adminhtml the current store resolves to the default
 * storefront store, so a repository with an implicit store returns store-scoped
 * values. Reading in one scope and writing in another would be worse than either
 * mistake alone — the drawer would show a store-1 value, the admin would accept
 * it as current, and the save would write it to store 0.
 */
class RowFormDataProvider implements FormDataProviderInterface
{
    public function __construct(
        private readonly RowGateway $gateway,
        private readonly DefaultScopeRunner $defaultScope,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function getData(array $config, array $params = []): array
    {
        $entityId = $params['entityId'] ?? null;

        // A new record has no row to load. The drawer only ever edits an
        // existing row, so this is the "opened without an id" case rather than
        // a create form, and empty is the right answer.
        if ($entityId === null || $entityId === '' || !$this->gateway->isUsable($config)) {
            return [];
        }

        try {
            $entity = $this->defaultScope->run(
                fn (): object => $this->gateway->load($config, $this->castIdentifier((string) $entityId))
            );

            return $this->gateway->toArray($entity);
        } catch (\Throwable $e) {
            // An unloadable row is an empty drawer, not a 500. Logged because
            // an empty drawer over a row the grid just rendered means the grid
            // and the repository disagree about what exists.
            $this->logger->error('Nebula quick edit could not load the row: ' . $e->getMessage(), [
                'exception' => $e,
                'grid_row' => $config['repository'] ?? $config['model'] ?? '',
                'row_id' => $entityId,
            ]);

            return [];
        }
    }

    /**
     * Matches {@see RowEditor::castIdentifier()}: most repositories type-hint
     * int and a numeric string would be a TypeError, while a genuinely string
     * key (country code, currency) must stay a string.
     */
    private function castIdentifier(string $rowId): int|string
    {
        return ctype_digit($rowId) ? (int) $rowId : $rowId;
    }
}
