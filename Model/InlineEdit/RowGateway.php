<?php

declare(strict_types=1);

namespace Nebula\Grid\Model\InlineEdit;

use Magento\Framework\Api\DataObjectHelper;
use Magento\Framework\Api\SimpleDataObjectConverter;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\AbstractModel;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;
use Magento\Framework\ObjectManagerInterface;

/**
 * Loads and saves one editable row, by whichever route its entity actually has.
 *
 * Two routes, because Magento genuinely has two. A repository is preferred and
 * is what `cms_block_listing` and `product_listing` use. But surveying all 71
 * grids for a rollout turned up that most editable-looking entities cannot use
 * one:
 *
 * - **No repository exists.** Search query, review rating, email template,
 *   sitemap and CMS variable are all `AbstractModel` with a resource model and
 *   no service contract at all.
 * - **A repository exists but returns a `Data\*` object.** Customer, customer
 *   group and sales rule hand back an `AbstractExtensibleObject`, which has no
 *   `addData()` or `getData()`. Those read through `__toArray()` and merge
 *   through `DataObjectHelper::populateWithArray()`, which only calls setters
 *   for the keys it is handed — a merge, not a replace.
 *
 * That is the same wall the form engine hit, and `phpstan.neon.dist` already
 * records the conclusion in its `AbstractModel::load()` suppression: the
 * equivalent service contract either does not exist or strips the data bag we
 * need. So a grid may declare `repository`, or `model` + `resource`.
 *
 * Those saves have the widest side effects in the application, so the two that
 * are enabled were proved safe by a *null round-trip* first — load, save with
 * nothing changed, diff the database. A customer keeps its addresses (only
 * `updated_at` moves), and a sales rule with real conditions comes back
 * byte-identical. Any further `Data\*` entity should earn its place the same
 * way, because `CustomerRepository::save()` deletes any address missing from
 * the object it is handed, and `RuleRepository::save()` rebuilds the whole rule
 * model from the data object.
 *
 * Both the reader ({@see RowFormDataProvider}) and the writer ({@see RowEditor})
 * go through here, so the drawer cannot load a row by one route and save it by
 * another.
 */
class RowGateway
{
    public function __construct(
        private readonly ObjectManagerInterface $objectManager,
        private readonly DataObjectHelper $dataObjectHelper
    ) {
    }

    /**
     * Read an entity's values, whichever kind it is.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $entity): array
    {
        if (method_exists($entity, 'getData')) {
            $data = $entity->getData();

            return is_array($data) ? $data : [];
        }

        // AbstractSimpleObject and everything extending it (every Api\Data\*
        // implementation) exposes its bag this way and nothing else.
        return method_exists($entity, '__toArray') ? $entity->__toArray() : [];
    }

    /**
     * One field's current value, for the response the drawer re-renders from.
     */
    public function valueOf(object $entity, string $key): mixed
    {
        if (method_exists($entity, 'getDataUsingMethod')) {
            return $entity->getDataUsingMethod($key);
        }

        $getter = 'get' . SimpleDataObjectConverter::snakeCaseToUpperCamelCase($key);

        return method_exists($entity, $getter) ? $entity->{$getter}() : ($this->toArray($entity)[$key] ?? null);
    }

    /**
     * Merge the posted values into the entity, keeping everything else.
     *
     * `addData()` for an AbstractModel. For an `Api\Data\*` object there is no
     * data bag, so this goes through `DataObjectHelper::populateWithArray()`,
     * which only calls setters for the keys it is given — so it merges rather
     * than replaces, which is what this whole feature rests on.
     *
     * @param array<string, mixed> $applied
     * @throws LocalizedException When a key has no setter on the entity.
     */
    public function merge(object $entity, array $applied): void
    {
        if (method_exists($entity, 'addData')) {
            $entity->addData($applied);

            return;
        }

        /*
         * Refuse a key the interface cannot set, rather than letting
         * populateWithArray() fall through to setCustomAttribute().
         *
         * That fallthrough is a real trap on customer: the grid's `name` and
         * `billing_telephone` columns are computed by the flat grid index and
         * have no setter on CustomerInterface, so marking one editable would
         * silently create an EAV custom attribute of that name instead of
         * failing. A definition bug should say so, not invent a column.
         */
        $unsettable = [];

        foreach (array_keys($applied) as $key) {
            $setter = 'set' . SimpleDataObjectConverter::snakeCaseToUpperCamelCase((string) $key);

            if (!method_exists($entity, $setter) && !method_exists($entity, 'setIs' . ucfirst((string) $key))) {
                $unsettable[] = (string) $key;
            }
        }

        if ($unsettable !== []) {
            throw new LocalizedException(__(
                'This grid declares %1 editable, but %2 cannot set it.',
                implode(', ', $unsettable),
                get_class($entity)
            ));
        }

        $this->dataObjectHelper->populateWithArray($entity, $applied, get_class($entity));
    }

    /**
     * True when the `editable` block names a usable route. Callers fail closed
     * on false rather than discovering it halfway through a save.
     *
     * @param array<string, mixed> $editable
     */
    public function isUsable(array $editable): bool
    {
        return (string) ($editable['repository'] ?? '') !== ''
            || ((string) ($editable['model'] ?? '') !== '' && (string) ($editable['resource'] ?? '') !== '');
    }

    /**
     * @param array<string, mixed> $editable
     * @throws LocalizedException When the row does not exist.
     */
    public function load(array $editable, int|string $rowId): object
    {
        $repositoryClass = (string) ($editable['repository'] ?? '');

        if ($repositoryClass !== '') {
            return $this->objectManager->get($repositoryClass)->getById($rowId);
        }

        $entity = $this->objectManager->create((string) $editable['model']);
        $resource = $this->objectManager->get((string) $editable['resource']);
        $resource->load($entity, $rowId);

        // `load()` on a missing id leaves a blank model rather than throwing, so
        // without this a save would create a *new* record instead of editing
        // the one that was asked for.
        if (!$entity->getId()) {
            throw new LocalizedException(__('This record no longer exists.'));
        }

        return $entity;
    }

    /**
     * @param array<string, mixed> $editable
     */
    public function save(array $editable, object $entity): void
    {
        $repositoryClass = (string) ($editable['repository'] ?? '');

        if ($repositoryClass !== '') {
            $this->objectManager->get($repositoryClass)->save($entity);

            return;
        }

        /** @var AbstractDb $resource */
        $resource = $this->objectManager->get((string) $editable['resource']);
        /** @var AbstractModel $entity */
        $resource->save($entity);
    }
}
