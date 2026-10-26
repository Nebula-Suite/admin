<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Model\Store;

use Magento\Store\Model\StoreManagerInterface;
use Throwable;

/**
 * The ONE store-view list every EmailTemplateEditor admin page (builder,
 * editor, design) offers for previews and store-scoped content — plus the
 * fallback resolution for a requested `?store=` id.
 *
 * Centralised because the three page blocks had drifted: the builder filtered
 * inactive store views and disambiguated labels by website, while the editor
 * and design pages offered inactive views with bare labels, and the design
 * page fataled (dev) / rendered blank (prod) on a deleted or bogus `?store=`.
 *
 *  - Active store views only — emails render in frontend, and an inactive
 *    view has no live sends to preview or chrome worth editing.
 *  - Labels are prefixed with the website name when more than one website
 *    exists (two store views can share a name).
 *  - {@see resolveStoreId()} never returns an id outside the list: an absent,
 *    non-numeric, deleted or inactive requested id falls back to the default
 *    store view (else the first listed view) — an unresolvable store must
 *    never fatal a page.
 */
class PreviewStoreList
{
    public function __construct(private readonly StoreManagerInterface $storeManager)
    {
    }

    /** @return array<int, array{id: int, label: string}> */
    public function stores(): array
    {
        $multiSite = count($this->storeManager->getWebsites()) > 1;

        $list = [];
        foreach ($this->storeManager->getStores() as $store) {
            if (!$store->getIsActive()) {
                continue;
            }
            $label = (string) $store->getName();
            if ($multiSite) {
                $label = (string) $store->getWebsite()->getName() . ' — ' . $label;
            }
            $list[] = ['id' => (int) $store->getId(), 'label' => $label];
        }

        return $list;
    }

    /**
     * The store view a page opens on when nothing (valid) is requested: the
     * default store view, else the first listed view, else 0 (no frontend
     * stores at all — the pages degrade rather than fatal).
     */
    public function defaultStoreId(): int
    {
        try {
            $defaultId = (int) $this->storeManager->getDefaultStoreView()?->getId();
        } catch (Throwable) {
            $defaultId = 0;
        }

        if ($defaultId === 0) {
            $stores = $this->stores();
            $defaultId = $stores[0]['id'] ?? 0;
        }

        return $defaultId;
    }

    /**
     * Resolve a requested `?store=` value against the real store list: the
     * requested view when it is listed (exists AND is active), else
     * {@see defaultStoreId()}. A bookmarked URL for a since-deleted store view
     * must degrade gracefully — resolving config against a nonexistent store id
     * throws NoSuchEntityException deep inside the scope resolver, which is an
     * exception page in developer mode and a blank content area in production.
     */
    public function resolveStoreId(mixed $requested): int
    {
        if (is_numeric($requested)) {
            $requestedId = (int) $requested;
            foreach ($this->stores() as $store) {
                if ($store['id'] === $requestedId) {
                    return $requestedId;
                }
            }
        }

        return $this->defaultStoreId();
    }
}
