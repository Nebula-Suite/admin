<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\DataProvider;

use Magento\Backend\Model\Session;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\InventoryApi\Api\Data\SourceInterface;
use Magento\InventoryApi\Api\SourceRepositoryInterface;
use Nebula\Component\Api\V1\DataProviderInterface;

/**
 * Loads one inventory source into the NebulaForm fields.
 *
 * Field keys are bare — `name`, not `general[name]` — because the form declares
 * `settings.fieldPrefix: "general"`, which namespaces the submit names only.
 * That is the shape `SourceHydrator::hydrate()` reads: it takes
 * `$data['general']` and passes it to `populateWithArray`, ignoring everything
 * else in the POST.
 *
 * The pickup-location fields are extension attributes on the way in and out
 * (`Magento_InventoryInStorePickup` plugs the repository to move them between
 * the source row and `getExtensionAttributes()`), so they are flattened here and
 * the form declares a `submitName` that nests them back under
 * `general[extension_attributes][…]` — which is where `populateWithArray` looks
 * for them.
 */
class SourceProvider implements DataProviderInterface
{
    public function __construct(
        private readonly SourceRepositoryInterface $sourceRepository,
        private readonly Session $session
    ) {
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function getData(array $config, array $params = []): array
    {
        $sourceCode = $params['entityId'] ?? null;

        if ($sourceCode === null || $sourceCode === '') {
            // A rejected *create*: core stashed the post before redirecting
            // back here, so put the values the admin typed back on the form.
            // Without it they return to an empty page holding an error about
            // values that are no longer on screen.
            return $this->stashedCreate();
        }

        try {
            $source = $this->sourceRepository->get((string) $sourceCode);
        } catch (NoSuchEntityException) {
            return [];
        }

        $data = [
            SourceInterface::SOURCE_CODE => $source->getSourceCode(),
            SourceInterface::NAME => $source->getName(),
            // The checkbox posts the string "1"/"0"; isEnabled() gives a bool,
            // which would render the box unchecked for `false` either way but
            // reads as the empty string in a value comparison.
            SourceInterface::ENABLED => $source->isEnabled() ? '1' : '0',
            SourceInterface::DESCRIPTION => $source->getDescription(),
            SourceInterface::LATITUDE => $source->getLatitude(),
            SourceInterface::LONGITUDE => $source->getLongitude(),
            SourceInterface::CONTACT_NAME => $source->getContactName(),
            SourceInterface::EMAIL => $source->getEmail(),
            SourceInterface::PHONE => $source->getPhone(),
            SourceInterface::FAX => $source->getFax(),
            SourceInterface::COUNTRY_ID => $source->getCountryId(),
            SourceInterface::REGION_ID => $source->getRegionId(),
            SourceInterface::REGION => $source->getRegion(),
            SourceInterface::CITY => $source->getCity(),
            SourceInterface::STREET => $source->getStreet(),
            SourceInterface::POSTCODE => $source->getPostcode(),
        ];

        $extension = $source->getExtensionAttributes();
        if ($extension !== null) {
            $data['is_pickup_location_active'] = $extension->getIsPickupLocationActive() ? '1' : '0';
            $data['frontend_name'] = $extension->getFrontendName();
            $data['frontend_description'] = $extension->getFrontendDescription();
        }

        $notices = $this->carrierLinkNotice($source);
        if ($notices !== []) {
            $data['_notices'] = $notices;
        }

        return $this->restoreFailedSave($data, (string) $sourceCode);
    }

    /**
     * Warn when this source carries carrier links, because it cannot be saved
     * and nothing on the page says so.
     *
     * `Source::isUseDefaultCarrierConfig()` returns a hard-coded `true` in Open
     * Source 2.4.9 — it never reads the `use_default_carrier_config` column —
     * and `CarrierLinksValidator` rejects any source that has links while that
     * is true. So one row in `inventory_source_carrier_link` makes a source
     * permanently unsavable from the admin, with an error about a Global
     * Shipping setting that appears in no admin screen.
     *
     * There is no admin UI for carrier links anywhere in Open Source, and
     * nothing in the whole vendor tree *reads* them: the only callers of
     * `getCarrierLinks()` are the validator that refuses them and the manager
     * that persists them. They are inert data, reachable only through the API.
     * So this says what is wrong and where the rows are, rather than offering
     * an editor for a feature with no consumer — and it certainly does not
     * delete someone's rows on their behalf.
     *
     * @return list<array{type: string, message: string}>
     */
    private function carrierLinkNotice(SourceInterface $source): array
    {
        $links = $source->getCarrierLinks();
        if (!is_array($links) || $links === []) {
            return [];
        }

        return [[
            'type' => 'warning',
            'message' => (string) __(
                'This source has %1 carrier link(s), which Magento refuses to save alongside the '
                . 'global shipping configuration — so saving this form will fail until they are '
                . 'removed from inventory_source_carrier_link. Nothing in Magento Open Source '
                . 'reads carrier links, and there is no admin screen for them; they can only have '
                . 'arrived through the API.',
                count($links)
            ),
        ]];
    }

    /**
     * Put the admin's rejected values back on the form.
     *
     * `Source\Save` stashes the posted data in the backend session on every
     * failure path, and core's own `SourceDataProvider` reads it back for the
     * same reason. Without this the admin returns to a page showing the stored
     * row — the error message would be about values that are no longer on
     * screen, which reads as the form having silently discarded the edit.
     *
     * Cleared on read, so a later visit to the same source shows the record
     * rather than a stale attempt.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function restoreFailedSave(array $data, string $sourceCode): array
    {
        $general = $this->stashedPost();

        // Only for the record it was posted against. A failed save on one
        // source must not bleed its values onto the next one opened.
        if ((string) ($general[SourceInterface::SOURCE_CODE] ?? '') !== $sourceCode) {
            return $data;
        }

        // And only when the stash came from editing this record. A rejected
        // *create* also carries the code — that is exactly why it was rejected
        // — and restoring it here would rewrite an existing source's fields
        // with values the admin typed for a different, never-created one.
        if (!isset($general['id_field_name'])) {
            return $data;
        }

        $this->session->getSourceFormData(true);

        return array_merge($data, $this->flatten($general));
    }

    /**
     * The rejected values from a failed create, for the blank form to show.
     *
     * @return array<string, mixed>
     */
    private function stashedCreate(): array
    {
        $general = $this->stashedPost();

        // An edit's stash belongs to the edit page, which claims it by code.
        // A create's does not carry `id_field_name` — that is exactly what
        // tells the two apart, here and in the redirect plugin.
        if ($general === [] || isset($general['id_field_name'])) {
            return [];
        }

        $this->session->getSourceFormData(true);

        return $this->flatten($general);
    }

    /**
     * The `general` block of whatever `Source\Save` last stashed, read without
     * clearing — the caller decides whether the stash is theirs to consume.
     *
     * @return array<string, mixed>
     */
    private function stashedPost(): array
    {
        $stashed = $this->session->getSourceFormData();

        return is_array($stashed) ? (array) ($stashed['general'] ?? []) : [];
    }

    /**
     * Posted shape to form shape: the pickup fields arrive nested, the way
     * `populateWithArray` wants them, and the form reads them flat.
     *
     * @param array<string, mixed> $general
     * @return array<string, mixed>
     */
    private function flatten(array $general): array
    {
        $extension = (array) ($general['extension_attributes'] ?? []);
        unset($general['extension_attributes'], $general['id_field_name']);

        return array_merge($general, $extension);
    }
}
