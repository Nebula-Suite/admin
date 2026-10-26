<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\OrderCreate\Configure;

use Magento\Catalog\Api\ProductCustomOptionRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Api\Data\StoreInterface;

/**
 * A product's custom options, posted as `options`. Applies to every product type.
 */
class CustomOptionsSection implements SectionInterface
{
    /** Core reads a 12-hour time as `hour` plus `day_part`, a 24-hour one as `hour` alone. */
    private const TIME_FORMAT_PATH = 'catalog/custom_options/time_format';

    /**
     * @param \Magento\Catalog\Api\ProductCustomOptionRepositoryInterface $optionRepository
     * @param \Magento\Framework\Pricing\PriceCurrencyInterface $priceCurrency
     * @param \Magento\Framework\App\Config\ScopeConfigInterface $scopeConfig
     */
    public function __construct(
        private readonly ProductCustomOptionRepositoryInterface $optionRepository,
        private readonly PriceCurrencyInterface $priceCurrency,
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * @param \Magento\Catalog\Model\Product $product
     * @param \Magento\Store\Api\Data\StoreInterface $store
     * @return array<string, mixed>|null
     */
    public function describe(Product $product, StoreInterface $store): ?array
    {
        $options = [];
        foreach ($this->optionRepository->getProductOptions($product) as $option) {
            $values = [];
            foreach ((array) $option->getValues() as $value) {
                $values[] = [
                    'id' => (string) $value->getOptionTypeId(),
                    'title' => (string) $value->getTitle(),
                    'price' => $this->price((float) $value->getPrice(), (string) $value->getPriceType(), $store),
                ];
            }
            $options[] = [
                'id' => (string) $option->getOptionId(),
                'title' => (string) $option->getTitle(),
                'type' => (string) $option->getType(),
                'required' => (bool) $option->getIsRequire(),
                'maxCharacters' => (int) $option->getMaxCharacters(),
                'price' => $this->price((float) $option->getPrice(), (string) $option->getPriceType(), $store),
                'values' => $values,
            ];
        }

        if ($options === []) {
            return null;
        }
        $time24h = $this->scopeConfig->getValue(self::TIME_FORMAT_PATH, ScopeInterface::SCOPE_STORE, $store->getId()) === '24h';

        return ['kind' => 'custom_options', 'options' => $options, 'time24h' => $time24h];
    }

    /**
     * @param float $price
     * @param string $priceType
     * @param \Magento\Store\Api\Data\StoreInterface $store
     * @return string the surcharge as shown beside the choice, '' when there is none
     */
    private function price(float $price, string $priceType, StoreInterface $store): string
    {
        if ($price == 0.0) {
            return '';
        }

        return $priceType === 'percent'
            ? sprintf('%s%%', rtrim(rtrim(number_format($price, 2, '.', ''), '0'), '.'))
            : $this->priceCurrency->format($price, false, 2, (int) $store->getId());
    }
}
