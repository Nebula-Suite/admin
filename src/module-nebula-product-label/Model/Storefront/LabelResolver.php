<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Model\Storefront;

use Magento\Catalog\Model\Product;
use Magento\Customer\Model\Context as CustomerContext;
use Magento\Framework\App\Http\Context as HttpContext;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\ProductLabel\Api\V1\Data\LabelInterface;
use Nebula\ProductLabel\Model\Config;
use Nebula\ProductLabel\Model\LabelImage;
use Nebula\ProductLabel\Model\PositionPool;
use Nebula\ProductLabel\Model\SourcePool;
use Nebula\ProductLabel\Model\Tone;

/**
 * The labels a set of products shows in this request, ready to draw.
 *
 * Every product of a render is resolved from the cached label list, the source matchers
 * prefetched for its collection, and fields the product already carries, so a listing costs no
 * query per card. Theme integrations (the NFT card provider, the product page block) only map the
 * result onto their own markup.
 */
class LabelResolver
{
    /** @var array<string, array<int, array<string, mixed>>> */
    private array $contextLabels = [];

    /** @var array<string, string> */
    private array $cacheKeys = [];

    public function __construct(
        private readonly ActiveLabels $activeLabels,
        private readonly LabelMatcher $matcher,
        private readonly TextVariables $textVariables,
        private readonly Stacking $stacking,
        private readonly SourcePool $sourcePool,
        private readonly ProductFactsReader $factsReader,
        private readonly Config $config,
        private readonly StoreManagerInterface $storeManager,
        private readonly HttpContext $httpContext,
        private readonly TimezoneInterface $timezone,
        private readonly PriceCurrencyInterface $priceCurrency,
        private readonly LabelImage $labelImage,
        private readonly PositionPool $positionPool
    ) {
    }

    /**
     * The labels of each product, keyed by product id, in stacking order per corner.
     *
     * Each label has `label_id`, `text` (variables filled; the alt text of an image label),
     * `position`, `priority`, `class` and `image` (a URL, or empty for a text label).
     *
     * @param Product[] $products
     * @param string $surface LabelInterface::SURFACE_LISTING or SURFACE_PDP
     * @return array<int, list<array{label_id: int, text: string, position: string, priority: int, class: string, image: string}>>
     */
    public function forProducts(array $products, string $surface): array
    {
        $labels = $this->labelsInContext($surface);
        if ($labels === [] || $products === []) {
            return [];
        }

        $needsFacts = $this->matcher->needsFacts($labels);
        $this->sourcePool->prefetch(array_map(static fn (Product $p): int => (int) $p->getId(), $products));

        $storeId = $this->storeId();
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $zone = $this->storeZone($storeId);
        $today = $now->setTimezone($zone)->format('Y-m-d');
        $formatPrice = fn (float $amount): string => (string) $this->priceCurrency->convertAndFormat($amount, false);
        $max = $this->config->maxPerPosition($storeId);

        $result = [];
        foreach ($products as $product) {
            $productId = (int) $product->getId();
            $facts = $needsFacts ? $this->factsReader->read($product, $today) : null;

            $resolved = [];
            foreach ($labels as $label) {
                if (!$this->matcher->matches($label, $facts, $productId)) {
                    continue;
                }
                $view = $this->view($label, $facts, $now, $zone, $formatPrice);
                if ($view !== null) {
                    $resolved[] = $view;
                }
            }

            if ($resolved !== []) {
                $result[$productId] = $this->stacking->stackFlat($resolved, $max);
            }
        }

        return $result;
    }

    /**
     * A cache key part for HTML that shows labels on this surface.
     *
     * It changes when a label is edited, when a label's window opens or closes (the ids in context
     * change), and once a day while a label's text or rule depends on the date.
     *
     * @param string $surface
     * @return string
     */
    public function cacheKey(string $surface): string
    {
        if (isset($this->cacheKeys[$surface])) {
            return $this->cacheKeys[$surface];
        }

        $labels = $this->labelsInContext($surface);
        if ($labels === []) {
            return $this->cacheKeys[$surface] = '';
        }

        $key = 'pl' . $this->activeLabels->version() . '.' . implode('-', array_column($labels, LabelInterface::LABEL_ID));
        foreach ($labels as $label) {
            if (
                $label[LabelInterface::SOURCE] === LabelInterface::SOURCE_NEW
                || TextVariables::dependsOnDate((string) $label[LabelInterface::TEXT])
            ) {
                $key .= '.' . (new \DateTimeImmutable('now', $this->storeZone($this->storeId())))->format('Ymd');
                break;
            }
        }

        return $this->cacheKeys[$surface] = $key;
    }

    /**
     * The class a drawn label carries: shape, type and tone. module.css paints the tone.
     *
     * @param array<string, mixed> $label
     * @return string
     */
    public static function cssClass(array $label): string
    {
        return 'nebula-product-label nebula-product-label--' . $label[LabelInterface::SHAPE]
            . ' nebula-product-label--' . $label[LabelInterface::TYPE]
            . ' nebula-product-label--tone-' . Tone::resolve((string) ($label[LabelInterface::TONE] ?? ''));
    }

    /**
     * @param string $surface
     * @return array<int, array<string, mixed>>
     */
    private function labelsInContext(string $surface): array
    {
        if (isset($this->contextLabels[$surface])) {
            return $this->contextLabels[$surface];
        }

        $storeId = $this->storeId();
        if (!$this->config->isEnabled($storeId)) {
            return $this->contextLabels[$surface] = [];
        }

        return $this->contextLabels[$surface] = $this->matcher->forContext(
            $this->activeLabels->all(),
            $storeId,
            (int) $this->httpContext->getValue(CustomerContext::CONTEXT_GROUP),
            (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s'),
            $surface
        );
    }

    /**
     * @param array<string, mixed> $label
     * @param ProductFacts|null $facts
     * @param \DateTimeImmutable $now
     * @param \DateTimeZone $zone
     * @param callable(float): string $formatPrice
     * @return array{label_id: int, text: string, position: string, priority: int, class: string, image: string}|null
     */
    private function view(
        array $label,
        ?ProductFacts $facts,
        \DateTimeImmutable $now,
        \DateTimeZone $zone,
        callable $formatPrice
    ): ?array {
        $text = $this->textVariables->apply((string) $label[LabelInterface::TEXT], $label, $facts, $now, $zone, $formatPrice);
        $image = $label[LabelInterface::TYPE] === LabelInterface::TYPE_IMAGE
            ? (string) $this->labelImage->url((string) $label[LabelInterface::IMAGE])
            : '';

        if ($image === '' && $text === '') {
            return null;
        }

        return [
            'label_id' => (int) $label[LabelInterface::LABEL_ID],
            'text' => $text,
            'position' => $this->positionPool->resolve((string) $label[LabelInterface::POSITION]),
            'priority' => (int) $label[LabelInterface::PRIORITY],
            'class' => self::cssClass($label),
            'image' => $image,
        ];
    }

    /**
     * @return int
     */
    private function storeId(): int
    {
        return (int) $this->storeManager->getStore()->getId();
    }

    /**
     * @param int $storeId
     * @return \DateTimeZone
     */
    private function storeZone(int $storeId): \DateTimeZone
    {
        return new \DateTimeZone((string) $this->timezone->getConfigTimezone(ScopeInterface::SCOPE_STORE, (string) $storeId));
    }
}
