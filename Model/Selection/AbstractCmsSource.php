<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Selection;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\ObjectManagerInterface;
use Nebula\Component\Api\V1\SelectionSourceInterface;

/**
 * The shared half of the CMS page and CMS block lookups.
 *
 * Content editors search these constantly and there is no quick route to a specific one today: the
 * title is the thing you remember and the identifier is the thing that appears in a `{{block}}`
 * directive or a URL, so both are matched and both are shown.
 *
 * Enabled state is put ON the row rather than filtered out. A disabled page is exactly the one
 * someone is hunting for when a URL 404s, so hiding it would remove the most useful result; saying
 * so on the row is what stops it being mistaken for a live page.
 */
abstract class AbstractCmsSource implements SelectionSourceInterface
{
    public function __construct(
        private readonly ObjectManagerInterface $objectManager,
        protected readonly UrlInterface $urlBuilder
    ) {
    }

    abstract protected function getCollectionName(): string;

    /** Primary key column, which is also the id parameter the edit route takes. */
    abstract protected function getIdField(): string;

    abstract protected function getRoute(): string;

    /**
     * @param array<int, string|int> $exclude
     * @return array<int, array<string, mixed>>
     */
    public function search(string $query, int $page, int $pageSize, array $exclude): array
    {
        $collection = $this->collection();

        foreach ($this->terms($query) as $term) {
            $like = ['like' => '%' . $term . '%'];
            $collection->addFieldToFilter(['title', 'identifier'], [$like, $like]);
        }

        $excludeIds = $this->ids($exclude);
        if ($excludeIds !== []) {
            $collection->addFieldToFilter($this->getIdField(), ['nin' => $excludeIds]);
        }

        $collection->setOrder('title', 'ASC');
        $collection->setPageSize($pageSize);
        $collection->setCurPage(max(1, $page));

        return $this->rows($collection);
    }

    /**
     * @param array<int, string|int> $values
     * @return array<int, array<string, mixed>>
     */
    public function resolve(array $values): array
    {
        $ids = $this->ids($values);
        if ($ids === []) {
            return [];
        }

        $collection = $this->collection();
        $collection->addFieldToFilter($this->getIdField(), ['in' => $ids]);

        return $this->rows($collection);
    }

    private function collection(): AbstractDb
    {
        /** @var AbstractDb $collection */
        $collection = $this->objectManager->create($this->getCollectionName());

        return $collection;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function rows(AbstractDb $collection): array
    {
        $rows = [];

        foreach ($collection as $entity) {
            $id = (int) $entity->getData($this->getIdField());
            $title = (string) $entity->getData('title');
            $identifier = (string) $entity->getData('identifier');
            $disabled = !$entity->getData('is_active');

            $rows[] = [
                'id' => $id,
                'title' => $title !== '' ? $title : $identifier,
                'identifier' => $identifier,
                'is_active' => !$disabled,
                'meta' => implode(' · ', array_filter([
                    $identifier,
                    $disabled ? (string) __('Disabled') : '',
                ])),
                'url' => $this->urlBuilder->getUrl($this->getRoute(), [$this->getIdField() => $id]),
            ];
        }

        return $rows;
    }

    /**
     * @return array<int, string>
     */
    private function terms(string $query): array
    {
        $parts = preg_split('/\s+/u', trim($query)) ?: [];

        return array_values(array_filter($parts, static fn (string $t): bool => $t !== ''));
    }

    /**
     * @param array<int, string|int> $values
     * @return array<int, int>
     */
    private function ids(array $values): array
    {
        $ids = array_map('intval', $values);

        return array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));
    }
}
