<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\DataProvider;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Tax\Api\TaxRateRepositoryInterface;
use Nebula\Component\Api\V1\FormDataProviderInterface;

/**
 * Form data for a tax rate.
 *
 * The postcode is one column holding two shapes. When `zip_is_range` is off it
 * is a literal postcode or pattern; when it is on, the same column stores
 * "from-to" and the form edits the halves separately. Core splits it in the
 * form block; the split belongs here instead, so the snippet can stay markup.
 */
class TaxRateProvider implements FormDataProviderInterface
{
    public function __construct(
        private readonly TaxRateRepositoryInterface $taxRateRepository
    ) {
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function getData(array $config, array $params = []): array
    {
        $entityId = (int) ($params['entityId'] ?? 0);

        if ($entityId === 0) {
            return [];
        }

        try {
            $rate = $this->taxRateRepository->get($entityId);
        } catch (NoSuchEntityException) {
            return [];
        }

        $titles = [];
        foreach ((array) $rate->getTitles() as $title) {
            $titles[(int) $title->getStoreId()] = (string) $title->getValue();
        }

        $data = [
            'tax_calculation_rate_id' => (string) $rate->getId(),
            'code' => (string) $rate->getCode(),
            'tax_country_id' => (string) $rate->getTaxCountryId(),
            'tax_region_id' => (string) (int) $rate->getTaxRegionId(),
            'tax_postcode' => (string) $rate->getTaxPostcode(),
            'rate' => (string) $rate->getRate(),
            'zip_is_range' => $rate->getZipIsRange() ? '1' : '0',
            'zip_from' => (string) $rate->getZipFrom(),
            'zip_to' => (string) $rate->getZipTo(),
            'titles' => $titles,
        ];

        // A rate saved as a range keeps the halves in tax_postcode as "from-to";
        // zip_from / zip_to are only populated on some paths, so derive them
        // rather than trusting them.
        if ($data['zip_is_range'] === '1' && str_contains($data['tax_postcode'], '-')) {
            [$from, $to] = explode('-', $data['tax_postcode'], 2);
            $data['zip_from'] = $from;
            $data['zip_to'] = $to;
        }

        return $data;
    }
}
