<?php

declare(strict_types=1);

namespace Nebula\Media\Api\V1;

/**
 * Somewhere a media file can be referenced from.
 *
 * The point of the seam is that "who uses this image?" has no single answer in Magento. Core
 * tracks CMS pages, blocks, categories and product descriptions in `media_content_asset`. A page
 * builder, a theme's JSON, a third-party slider and a customer's own template each know about
 * references core has never heard of. Rather than free guessing, each of those contributes a
 * source and free asks all of them.
 *
 * A SOURCE MUST NOT GUESS. Returning an empty list means "I looked and there are none", and free
 * acts on that by allowing a move or a delete. A source that cannot answer must throw, which makes
 * the whole question unanswerable rather than quietly answering "unused" — see
 * {@see \Nebula\Media\Model\Usage\MediaUsagePool} for what free does with that.
 */
interface MediaUsageSourceInterface
{
    /**
     * A short name for this source, shown to a merchant beside the references it found.
     *
     * Merchant-facing: "CMS content", not "Nebula\Media\Model\Usage\CoreContentUsageSource".
     */
    public function getLabel(): string;

    /**
     * Every reference this source knows of, for the given media-relative paths.
     *
     * Paths carry NO leading slash, matching `media_gallery_asset.path` and Nebula's own index.
     *
     * Asked in bulk because the caller has a selection: a merchant moving forty files should cost
     * one query per source, not forty. Paths with no references may be omitted from the result or
     * mapped to an empty array; both mean the same thing.
     *
     * @param string[] $relativePaths
     * @return array<string, \Nebula\Media\Model\Usage\MediaUsage[]> keyed by path
     */
    public function findUsages(array $relativePaths): array;
}
