<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Bundle;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Reads and writes a bundle option's description, picture and view (`nebula_bundle_option_content`).
 *
 * Store 0 holds the default description, the picture and the view, which are global. A store view row holds
 * only that view's description; an empty one falls back to the default. The picture is stored
 * relative to the media directory, so it survives a change of media URL.
 */
class OptionContent
{
    private const TABLE = 'nebula_bundle_option_content';

    /** How a storefront may render an option's products; no stored view means auto. */
    public const VIEWS = ['cards', 'rows', 'chips'];

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * Load the content of many options in one query.
     *
     * @param int[] $optionIds
     * @param int $storeId
     * @return array<int, array{description: string, own_description: string, default_description: string,
     *         image: string, image_url: string, view: string}> `description` is what the store view shows;
     *         `own_description` is what the admin edits at this scope; `view` is one of VIEWS, or '' for auto
     */
    public function read(array $optionIds, int $storeId): array
    {
        $optionIds = array_values(array_unique(array_filter(array_map('intval', $optionIds))));
        if ($optionIds === []) {
            return [];
        }

        $connection = $this->resource->getConnection();
        $rows = $connection->fetchAll(
            $connection->select()
                ->from($this->resource->getTableName(self::TABLE))
                ->where('option_id IN (?)', $optionIds)
                ->where('store_id IN (?)', array_unique([0, $storeId]))
        );

        $byOption = [];
        foreach ($rows as $row) {
            $byOption[(int) $row['option_id']][(int) $row['store_id']] = $row;
        }

        $mediaUrl = $this->mediaUrl();
        $content = [];
        foreach ($byOption as $optionId => $stores) {
            $default = (string) ($stores[0]['description'] ?? '');
            $own = $storeId !== 0 ? (string) ($stores[$storeId]['description'] ?? '') : $default;
            $image = (string) ($stores[0]['image'] ?? '');
            $content[$optionId] = [
                'description' => $own !== '' ? $own : $default,
                'own_description' => $own,
                'default_description' => $default,
                'image' => $image,
                'image_url' => $image !== '' ? $mediaUrl . $image : '',
                'view' => $this->knownView((string) ($stores[0]['view'] ?? '')) ?? '',
            ];
        }

        return $content;
    }

    /**
     * Write one option's content. A null argument was not posted and leaves the stored value alone.
     *
     * @param int $optionId
     * @param int $storeId
     * @param string|null $description
     * @param string|null $image a media-relative path, or the picker's absolute media URL
     * @param string|null $view one of VIEWS; anything else stores auto
     * @return void
     * @throws LocalizedException when the picture is not in the media directory
     */
    public function write(
        int $optionId,
        int $storeId,
        ?string $description,
        ?string $image,
        ?string $view = null
    ): void {
        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);

        if ($image !== null) {
            $connection->insertOnDuplicate(
                $table,
                ['option_id' => $optionId, 'store_id' => 0, 'image' => $this->mediaPath($image)],
                ['image']
            );
        }
        if ($view !== null) {
            $connection->insertOnDuplicate(
                $table,
                ['option_id' => $optionId, 'store_id' => 0, 'view' => $this->knownView($view)],
                ['view']
            );
        }
        if ($description !== null) {
            $description = trim($description);
            $connection->insertOnDuplicate(
                $table,
                ['option_id' => $optionId, 'store_id' => $storeId, 'description' => $description !== '' ? $description : null],
                ['description']
            );
        }

        $connection->delete($table, [
            'option_id = ?' => $optionId,
            'description IS NULL',
            'image IS NULL',
            'view IS NULL',
        ]);
    }

    /**
     * @param string $view
     * @return string|null the view when it is one of VIEWS, else null for auto
     */
    private function knownView(string $view): ?string
    {
        return in_array($view, self::VIEWS, true) ? $view : null;
    }

    /**
     * @param string $image
     * @return string|null the path relative to the media directory, null for none
     * @throws LocalizedException
     */
    private function mediaPath(string $image): ?string
    {
        $image = trim($image);
        if ($image === '') {
            return null;
        }
        foreach ([$this->mediaUrl(), $this->mediaUrl(true)] as $base) {
            if ($base !== '' && str_starts_with($image, $base)) {
                $image = substr($image, strlen($base));
                break;
            }
        }
        $image = ltrim($image, '/');
        if (preg_match('#^[a-z][a-z0-9+.-]*:|(^|/)\.\.(/|$)#i', $image) === 1 || strlen($image) > 255) {
            throw new LocalizedException(__('The option picture must be an image from the media library.'));
        }
        return $image;
    }

    /**
     * @param bool $secure
     * @return string
     */
    private function mediaUrl(bool $secure = false): string
    {
        return (string) $this->storeManager->getStore()->getBaseUrl(UrlInterface::URL_TYPE_MEDIA, $secure);
    }
}
