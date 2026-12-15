<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\ScopeHint;

use Magento\Config\Model\Config\Structure\Element\Field;
use Magento\Framework\App\RequestInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Api\Data\WebsiteInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Where a config field's value comes from, seen from the scope the config page is open at.
 *
 * Below: the websites and store views under the current scope that saved a value of their own
 * which differs from what they would inherit. Above: at a website or store view, whether the
 * field inherits its value or overrides the parent's, and which parent that is.
 *
 * @phpstan-type Source array{
 *     own: bool,
 *     same: bool,
 *     display: string,
 *     parentDisplay: string,
 *     parentType: string,
 *     parentId: int,
 *     parentName: string
 * }
 */
class Resolver
{
    public const TYPE_DEFAULT = 'default';

    public function __construct(
        private readonly ConfigValues $values,
        private readonly ValueFormatter $formatter,
        private readonly StoreManagerInterface $storeManager,
        private readonly RequestInterface $request
    ) {
    }

    /**
     * Scopes under the current one whose saved value differs from what they would inherit.
     *
     * @return list<ScopeOverride>
     */
    public function below(string $path, ?Field $field): array
    {
        if ($this->currentStore() !== null) {
            return [];
        }
        $website = $this->currentWebsite();
        if ($website === null && $this->request->getParam('website')) {
            return [];
        }
        $saved = $this->values->saved($path);
        $overrides = [];

        if ($website === null) {
            $default = $this->values->defaultValue($path);
            foreach ($this->storeManager->getWebsites() as $candidate) {
                $id = (int) $candidate->getId();
                if (
                    array_key_exists($id, $saved[ConfigValues::WEBSITES])
                    && $this->differ($default, $saved[ConfigValues::WEBSITES][$id])
                ) {
                    $value = $saved[ConfigValues::WEBSITES][$id];
                    $overrides[] = new ScopeOverride(
                        ConfigValues::WEBSITES,
                        (string) $candidate->getCode(),
                        (string) $candidate->getName(),
                        $id,
                        (string) $candidate->getCode(),
                        $value,
                        $this->formatter->format($value, $field)
                    );
                }
            }
        }

        foreach ($this->storeManager->getStores() as $store) {
            $id = (int) $store->getId();
            $websiteId = (int) $store->getWebsiteId();
            if ($website !== null && $websiteId !== (int) $website->getId()) {
                continue;
            }
            if (!array_key_exists($id, $saved[ConfigValues::STORES])) {
                continue;
            }
            $value = $saved[ConfigValues::STORES][$id];
            if (!$this->differ($this->values->websiteValue($path, $websiteId), $value)) {
                continue;
            }
            $overrides[] = new ScopeOverride(
                ConfigValues::STORES,
                (string) $store->getCode(),
                (string) $store->getName(),
                $id,
                $this->websiteCode($websiteId),
                $value,
                $this->formatter->format($value, $field)
            );
        }

        return $overrides;
    }

    /**
     * At a website or store view: the field's value and the parent scope it inherits from or overrides.
     *
     * @return Source|null Null at Default Config, and when an inherited value is empty
     */
    public function above(string $path, ?Field $field): ?array
    {
        $store = $this->currentStore();
        $website = $store !== null
            ? $this->websiteById((int) $store->getWebsiteId())
            : $this->currentWebsite();
        if ($website === null) {
            return null;
        }
        $websiteId = (int) $website->getId();
        $saved = $this->values->saved($path);

        if ($store !== null) {
            $storeId = (int) $store->getId();
            $own = array_key_exists($storeId, $saved[ConfigValues::STORES]);
            $ownValue = $own ? $saved[ConfigValues::STORES][$storeId] : null;
            $parentValue = $this->values->websiteValue($path, $websiteId);
            $fromWebsite = array_key_exists($websiteId, $saved[ConfigValues::WEBSITES]);
            $parentType = $fromWebsite ? ConfigValues::WEBSITES : self::TYPE_DEFAULT;
            $parentId = $fromWebsite ? $websiteId : 0;
            $parentName = $fromWebsite ? (string) $website->getName() : (string) __('Default Config');
        } else {
            $own = array_key_exists($websiteId, $saved[ConfigValues::WEBSITES]);
            $ownValue = $own ? $saved[ConfigValues::WEBSITES][$websiteId] : null;
            $parentValue = $this->values->defaultValue($path);
            $parentType = self::TYPE_DEFAULT;
            $parentId = 0;
            $parentName = (string) __('Default Config');
        }

        $parentDisplay = $this->formatter->format($parentValue, $field);
        if (!$own && $parentDisplay === '') {
            return null;
        }

        return [
            'own' => $own,
            'same' => $own && !$this->differ($parentValue, $ownValue),
            'display' => $own ? $this->formatter->format($ownValue, $field) : $parentDisplay,
            'parentDisplay' => $parentDisplay,
            'parentType' => $parentType,
            'parentId' => $parentId,
            'parentName' => $parentName,
        ];
    }

    /**
     * Whether two config values differ, comparing scalars as strings and structures exactly.
     */
    private function differ(mixed $parent, mixed $own): bool
    {
        if (is_array($parent) || is_array($own)) {
            return $parent !== $own;
        }

        return (string) $parent !== (string) $own;
    }

    private function currentStore(): ?StoreInterface
    {
        $param = $this->request->getParam('store');
        if ($param === null || $param === '') {
            return null;
        }
        try {
            return $this->storeManager->getStore($param);
        } catch (\Throwable) {
            return null;
        }
    }

    private function currentWebsite(): ?WebsiteInterface
    {
        $param = $this->request->getParam('website');
        if ($param === null || $param === '') {
            return null;
        }
        try {
            return $this->storeManager->getWebsite($param);
        } catch (\Throwable) {
            return null;
        }
    }

    private function websiteById(int $id): ?WebsiteInterface
    {
        try {
            return $this->storeManager->getWebsite($id);
        } catch (\Throwable) {
            return null;
        }
    }

    private function websiteCode(int $websiteId): string
    {
        return (string) $this->websiteById($websiteId)?->getCode();
    }
}
