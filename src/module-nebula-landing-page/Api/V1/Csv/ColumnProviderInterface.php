<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Api\V1\Csv;

use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;

/**
 * Extra columns for the landing page CSV import and export, registered in the `columnProviders`
 * argument of `Nebula\LandingPage\Model\Csv\PageRow`.
 *
 * A column missing from the file must leave the stored value alone, an empty cell clears it, the
 * same rule the built in columns follow.
 *
 * @api
 */
interface ColumnProviderInterface
{
    /**
     * Column names this provider owns. They may not repeat a built in column or another provider's.
     *
     * @return string[]
     */
    public function columns(): array;

    /**
     * What is wrong with a row, one message per problem, keyed by the column at fault.
     *
     * @param array<string, mixed> $row
     * @param array<string, int> $storeIdByCode
     * @param bool $isNew the identity matches no stored page
     * @return array<string, string>
     */
    public function errors(array $row, array $storeIdByCode, bool $isNew): array;

    /**
     * Fields to add to the form post the page is saved from. A key the built in post already has is an error.
     * The import saves through the form save pipeline, so persist these from nebula_form_save_after.
     *
     * @param array<string, mixed> $row
     * @param array<string, int> $storeIdByCode
     * @param LandingPageInterface|null $existing the page the row updates, null for a new one
     * @return array<string, mixed>
     */
    public function toPost(array $row, array $storeIdByCode, ?LandingPageInterface $existing): array;

    /**
     * Export cells for a stored page, keyed by column.
     *
     * @return array<string, string>
     */
    public function fromPage(LandingPageInterface $page): array;
}
