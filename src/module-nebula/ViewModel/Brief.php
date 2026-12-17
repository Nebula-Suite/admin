<?php

declare(strict_types=1);

namespace Nebula\Core\ViewModel;

use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Data\Form\FormKey\Validator as FormKeyValidator;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\Serialize\SerializerInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Core\Api\V1\BriefScopeInterface;
use Nebula\Core\Model\Brief\BlockPool;
use Nebula\Core\Model\Brief\Headline;
use Nebula\Core\Model\Brief\Preset;
use Nebula\Core\Model\Brief\PresetPool;
use Nebula\Core\Model\Brief\ScopeFactory;
use Psr\Log\LoggerInterface;

/**
 * Morning Brief tab: the scope from the request, a templated headline and the blocks
 * the admin may see, hidden and ordered by their role preset. Output is cached five minutes per admin session, because rows
 * carry secret-key URLs that only that session can follow.
 */
class Brief implements ArgumentInterface
{
    public const PARAM_STORE = 'brief_store';
    public const PARAM_PERIOD = 'brief_period';
    public const PARAM_PRESET = 'brief_preset';
    private const CACHE_LIFETIME = 300;
    private const CACHE_TAG = 'NEBULA_BRIEF';

    private ?BriefScopeInterface $scope = null;

    private ?Preset $preset = null;

    /** @var string[]|null */
    private ?array $allowedIds = null;

    /** @var array{headline: array<string, mixed>, blocks: array<int, array<string, mixed>>}|null */
    private ?array $data = null;

    public function __construct(
        private readonly BlockPool $blockPool,
        private readonly PresetPool $presetPool,
        private readonly AuthorizationInterface $authorization,
        private readonly FormKeyValidator $formKeyValidator,
        private readonly ScopeFactory $scopeFactory,
        private readonly Headline $headline,
        private readonly RequestInterface $request,
        private readonly StoreManagerInterface $storeManager,
        private readonly PriceCurrencyInterface $priceCurrency,
        private readonly AuthSession $authSession,
        private readonly FormKey $formKey,
        private readonly CacheInterface $cache,
        private readonly SerializerInterface $serializer,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @return BriefScopeInterface
     */
    public function getScope(): BriefScopeInterface
    {
        return $this->scope ??= $this->scopeFactory->create(
            (int) $this->request->getParam(self::PARAM_STORE, 0),
            (int) $this->request->getParam(self::PARAM_PERIOD, ScopeFactory::PERIODS[0])
        );
    }

    /**
     * The preset this admin reads: the one they picked in the form, else the one they
     * picked before, else the best fit for their ACL. Picking needs a valid form key.
     *
     * @return Preset
     */
    public function getPreset(): Preset
    {
        if ($this->preset !== null) {
            return $this->preset;
        }
        $requested = $this->request->getParam(self::PARAM_PRESET);

        return $this->preset = $this->presetPool->resolve(
            [...$this->blockPool->getKnownIds(), Headline::ID],
            $this->allowedIds(),
            is_string($requested) && $requested !== '' ? $requested : null,
            $this->formKeyValidator->validate($this->request)
        );
    }

    /**
     * Presets worth offering this admin; the switch shows only when there are two or more.
     *
     * @return array<int, array{value: string, label: string}>
     */
    public function getPresetOptions(): array
    {
        $options = [];
        foreach ($this->presetPool->getOptions($this->allowedIds()) as $preset) {
            $options[] = ['value' => $preset->getId(), 'label' => $preset->getLabel()];
        }

        return $options;
    }

    /**
     * @return string
     */
    public function getFormKey(): string
    {
        return $this->formKey->getFormKey();
    }

    /**
     * @return array<int, array{id: string, title: string, rows: array<int, array<string, mixed>>}>
     */
    public function getBlocks(): array
    {
        return $this->load()['blocks'];
    }

    /**
     * One sentence on revenue and orders against the period before. Never a
     * superlative: the only comparison is the previous period of the same length.
     *
     * @return string plain text, already translated
     */
    public function getHeadline(): string
    {
        $figures = $this->load()['headline'];
        if ($figures === []) {
            return '';
        }
        $days = $this->getScope()->getPeriodDays();
        $orders = (int) $figures['orders'];
        if ($orders === 0) {
            return (string) __('No orders in the last %1 days.', $days);
        }
        $sentence = (string) __(
            'The last %1 days brought in %2 from %3 orders.',
            $days,
            $this->formatPrice((float) $figures['revenue']),
            $orders
        );
        $previous = (float) $figures['previous_revenue'];
        if ($previous <= 0.0) {
            return $sentence;
        }
        $change = (int) round(((float) $figures['revenue'] - $previous) / $previous * 100);
        $comparison = match (true) {
            $change > 0 => __('That is %1% up on the %2 days before.', $change, $days),
            $change < 0 => __('That is %1% down on the %2 days before.', abs($change), $days),
            default => __('That is level with the %1 days before.', $days),
        };

        return $sentence . ' ' . $comparison;
    }

    /**
     * @return array<int, array{value: int, label: string}> 0 is every store view
     */
    public function getStoreOptions(): array
    {
        $options = [['value' => 0, 'label' => (string) __('All store views')]];
        foreach ($this->storeManager->getStores() as $store) {
            $options[] = ['value' => (int) $store->getId(), 'label' => (string) $store->getName()];
        }

        return $options;
    }

    /**
     * @return array<int, array{value: int, label: string}>
     */
    public function getPeriodOptions(): array
    {
        return array_map(
            static fn (int $days): array => ['value' => $days, 'label' => (string) __('%1 days', $days)],
            ScopeFactory::PERIODS
        );
    }

    /**
     * @return int selected store view id, 0 for all
     */
    public function getSelectedStoreId(): int
    {
        $ids = $this->getScope()->getStoreIds();

        return count($ids) === 1 && count($this->storeManager->getStores()) > 1 ? $ids[0] : 0;
    }

    /**
     * @return array{headline: array<string, mixed>, blocks: array<int, array<string, mixed>>}
     */
    private function load(): array
    {
        if ($this->data !== null) {
            return $this->data;
        }
        $key = $this->cacheKey();
        $cached = $this->cache->load($key);
        if (is_string($cached) && $cached !== '') {
            $data = $this->serializer->unserialize($cached);
            if (is_array($data) && isset($data['headline'], $data['blocks'])) {
                return $this->data = $data;
            }
        }
        $scope = $this->getScope();
        $preset = $this->getPreset();
        $headline = [];
        if ($preset->shows(Headline::ID) && in_array(Headline::ID, $this->allowedIds(), true)) {
            try {
                $headline = $this->headline->getFigures($scope);
            } catch (\Throwable $e) {
                $this->logger->warning('Morning Brief headline failed', ['exception' => $e]);
            }
        }
        $this->data = ['headline' => $headline, 'blocks' => $this->blockPool->getBlocks($scope, $preset)];
        $this->cache->save(
            (string) $this->serializer->serialize($this->data),
            $key,
            [self::CACHE_TAG],
            self::CACHE_LIFETIME
        );

        return $this->data;
    }

    /**
     * @return string[] block ids the admin may see, the headline included
     */
    private function allowedIds(): array
    {
        if ($this->allowedIds === null) {
            $this->allowedIds = $this->blockPool->getAllowedIds();
            if ($this->authorization->isAllowed(Headline::ACL_RESOURCE)) {
                $this->allowedIds[] = Headline::ID;
            }
        }

        return $this->allowedIds;
    }

    /**
     * @return string
     */
    private function cacheKey(): string
    {
        $scope = $this->getScope();
        $user = $this->authSession->getUser();

        return 'nebula_brief_' . hash('sha256', implode('|', [
            $user ? (int) $user->getId() : 0,
            $this->formKey->getFormKey(),
            $this->getPreset()->getId(),
            implode(',', $scope->getStoreIds()),
            $scope->getPeriodDays(),
            $scope->getPeriodEnd()->format('Y-m-d H'),
        ]));
    }

    /**
     * @param float $amount in base currency of the default store
     * @return string
     */
    private function formatPrice(float $amount): string
    {
        $store = $this->storeManager->getStore($this->getScope()->getStoreIds()[0]);

        return $this->priceCurrency->format(
            $amount,
            false,
            0,
            $store,
            $store->getBaseCurrencyCode()
        );
    }
}
