<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Model\Csv;

use Magento\Framework\Exception\LocalizedException;
use Nebula\LandingPage\Api\V1\Csv\ColumnProviderInterface;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;
use Nebula\LandingPage\Model\CampaignTime;
use Nebula\LandingPage\Model\UrlKey;

/**
 * One landing page as one CSV row, in both directions.
 *
 * The import and export entities only move rows between the file and this class, so the format
 * is defined and tested in one place. Pages are identified by their default URL key and stores by
 * code, never by id, because ids differ per shop and a file exported on staging has to import on
 * production. Cells that hold several values join them with a pipe, which neither a URL key nor a
 * store code can contain.
 *
 * **A column missing from the file leaves the stored value alone**, the same rule SavePayload
 * applies to a column missing from a form post. A column present but empty clears it.
 */
class PageRow
{
    public const LIST_SEPARATOR = '|';

    public const STORE_CODES = 'store_codes';
    public const STORE_URL_KEYS = 'store_url_keys';
    public const HUB_PAGES = 'hub_pages';

    /** The store code that stands for "all store views" (store id 0). */
    public const ALL_STORE_VIEWS = 'admin';

    /** @var string[] */
    public const COLUMNS = [
        LandingPageInterface::URL_KEY,
        LandingPageInterface::TITLE,
        LandingPageInterface::HEADING,
        LandingPageInterface::IS_ACTIVE,
        self::STORE_CODES,
        self::STORE_URL_KEYS,
        LandingPageInterface::LAYOUT,
        LandingPageInterface::DISPLAY_MODE,
        LandingPageInterface::CONTENT,
        LandingPageInterface::SKU_LIST,
        self::HUB_PAGES,
        LandingPageInterface::HUB_TITLE,
        LandingPageInterface::ROBOTS,
        LandingPageInterface::CANONICAL_MODE,
        LandingPageInterface::CANONICAL_URL,
        LandingPageInterface::META_TITLE,
        LandingPageInterface::META_DESCRIPTION,
        LandingPageInterface::META_KEYWORDS,
        LandingPageInterface::ACTIVE_FROM,
        LandingPageInterface::ACTIVE_TO,
        LandingPageInterface::WINDOW_REDIRECT_TYPE,
        LandingPageInterface::WINDOW_REDIRECT_TARGET,
    ];

    /** Columns that go to the form payload as they are. */
    private const PLAIN = [
        LandingPageInterface::TITLE,
        LandingPageInterface::HEADING,
        LandingPageInterface::IS_ACTIVE,
        LandingPageInterface::LAYOUT,
        LandingPageInterface::DISPLAY_MODE,
        LandingPageInterface::CONTENT,
        LandingPageInterface::HUB_TITLE,
        LandingPageInterface::ROBOTS,
        LandingPageInterface::CANONICAL_MODE,
        LandingPageInterface::CANONICAL_URL,
        LandingPageInterface::META_TITLE,
        LandingPageInterface::META_DESCRIPTION,
        LandingPageInterface::META_KEYWORDS,
        LandingPageInterface::ACTIVE_FROM,
        LandingPageInterface::ACTIVE_TO,
        LandingPageInterface::WINDOW_REDIRECT_TYPE,
        LandingPageInterface::WINDOW_REDIRECT_TARGET,
    ];

    private const DISPLAY_MODES = [
        LandingPageInterface::DISPLAY_MODE_CONTENT,
        LandingPageInterface::DISPLAY_MODE_PRODUCTS,
        LandingPageInterface::DISPLAY_MODE_BOTH,
    ];

    private const CANONICAL_MODES = [
        LandingPageInterface::CANONICAL_SELF,
        LandingPageInterface::CANONICAL_NONE,
        LandingPageInterface::CANONICAL_CUSTOM,
    ];

    /**
     * @param ColumnProviderInterface[] $columnProviders extra columns, for example from nebula-pro
     */
    public function __construct(
        private readonly UrlKey $urlKey,
        private readonly CampaignTime $campaignTime,
        private readonly array $columnProviders = []
    ) {
    }

    /**
     * Every column the import accepts and the export offers: the built in ones, then each provider's.
     *
     * @return string[]
     * @throws LocalizedException when two providers claim the same column
     */
    public function columns(): array
    {
        $columns = self::COLUMNS;
        foreach ($this->columnProviders as $name => $provider) {
            $own = $provider->columns();
            $clash = array_unique(array_merge(
                array_intersect($columns, $own),
                array_keys(array_filter(array_count_values($own), static fn (int $n): bool => $n > 1))
            ));
            if ($clash !== []) {
                throw new LocalizedException(__(
                    'CSV column provider "%1" repeats the column %2.',
                    $name,
                    implode(', ', $clash)
                ));
            }
            $columns = array_merge($columns, $provider->columns());
        }

        return $columns;
    }

    /**
     * The default URL key a row identifies its page by, in the form it is stored.
     *
     * @param array<string, mixed> $row
     */
    public function identity(array $row): string
    {
        return $this->urlKey->normalise((string) ($row[LandingPageInterface::URL_KEY] ?? ''));
    }

    /**
     * What is wrong with a row, one message per problem, keyed by the column at fault.
     *
     * @param array<string, mixed> $row
     * @param array<string, int> $storeIdByCode every store view code, plus "admin" for all views
     * @param bool $isNew the identity matches no stored page, so the required columns must be present
     * @return array<string, string>
     */
    public function errors(array $row, array $storeIdByCode, bool $isNew): array
    {
        $errors = [];

        if ($this->identity($row) === '') {
            $errors[LandingPageInterface::URL_KEY] = (string) __('The URL key is required to identify the page.');
        }

        if ($isNew) {
            foreach ([LandingPageInterface::TITLE, self::STORE_CODES] as $required) {
                if (trim((string) ($row[$required] ?? '')) === '') {
                    $errors[$required] = (string) __('"%1" is required for a new page.', $required);
                }
            }
        }

        if (array_key_exists(self::STORE_CODES, $row) && trim((string) $row[self::STORE_CODES]) !== '') {
            $unknown = array_diff($this->split($row[self::STORE_CODES]), array_keys($storeIdByCode));
            if ($unknown !== []) {
                $errors[self::STORE_CODES] = (string) __('Unknown store view code: %1.', implode(', ', $unknown));
            }
        }

        if (array_key_exists(self::STORE_URL_KEYS, $row)) {
            $message = $this->storeUrlKeysError((string) $row[self::STORE_URL_KEYS], $storeIdByCode);
            if ($message !== null) {
                $errors[self::STORE_URL_KEYS] = $message;
            }
        }

        $errors += $this->enumErrors($row);

        foreach ($this->columnProviders as $provider) {
            $errors += $provider->errors($row, $storeIdByCode, $isNew);
        }

        $windowLabels = [LandingPageInterface::ACTIVE_FROM => 'Live From', LandingPageInterface::ACTIVE_TO => 'Live Until'];
        foreach ($windowLabels as $column => $label) {
            $value = trim((string) ($row[$column] ?? ''));
            if ($value === '') {
                continue;
            }
            try {
                $this->campaignTime->toUtc($value, $label);
            } catch (LocalizedException $e) {
                $errors[$column] = $e->getMessage();
            }
        }

        return $errors;
    }

    /**
     * The form post SavePayload::applyTo() turns into a saved page.
     *
     * Store views, hub pages and the per view URL keys are relations, so they are built here and
     * not passed through. A relation column missing from the file keeps what the page has now.
     *
     * @param array<string, mixed> $row
     * @param array<string, int> $storeIdByCode
     * @param LandingPageInterface|null $existing the page the row updates, null for a new one
     * @param int[]|null $hubPageIds resolved hub pages, null to keep the current ones
     * @return array<string, mixed>
     */
    public function toPost(
        array $row,
        array $storeIdByCode,
        ?LandingPageInterface $existing,
        ?array $hubPageIds
    ): array {
        $post = [LandingPageInterface::URL_KEY => $this->identity($row)];

        foreach (self::PLAIN as $column) {
            if (array_key_exists($column, $row)) {
                $post[$column] = $row[$column];
            }
        }

        if (array_key_exists(LandingPageInterface::SKU_LIST, $row)) {
            $post[LandingPageInterface::SKU_LIST] = $this->split($row[LandingPageInterface::SKU_LIST]);
        }

        $post['store_id'] = array_key_exists(self::STORE_CODES, $row)
            ? array_values(array_unique(array_map(
                static fn (string $code): int => $storeIdByCode[$code],
                $this->split($row[self::STORE_CODES])
            )))
            : ($existing?->getStoreIds() ?? []);

        if (array_key_exists(self::STORE_URL_KEYS, $row)) {
            $post[LandingPageInterface::STORE_URL_KEYS] = $this->parseStoreUrlKeys(
                (string) $row[self::STORE_URL_KEYS],
                $storeIdByCode
            );
        }

        $post[LandingPageInterface::HUB_PAGE_IDS] = $hubPageIds ?? ($existing?->getHubPageIds() ?? []);

        foreach ($this->columnProviders as $name => $provider) {
            $extra = $provider->toPost($row, $storeIdByCode, $existing);
            $clash = array_intersect(array_keys($extra), array_keys($post));
            if ($clash !== []) {
                throw new LocalizedException(__(
                    'CSV column provider "%1" may not set the post key %2.',
                    $name,
                    implode(', ', $clash)
                ));
            }
            $post += $extra;
        }

        return $post;
    }

    /**
     * A stored page as an export row.
     *
     * @param array<int, string> $storeCodeById
     * @param string[] $hubUrlKeys default URL keys of the listed pages, in hub order
     * @return array<string, string>
     */
    public function fromPage(LandingPageInterface $page, array $storeCodeById, array $hubUrlKeys): array
    {
        $storeCodes = array_map(
            static fn (int $id): string => $id === 0 ? self::ALL_STORE_VIEWS : ($storeCodeById[$id] ?? ''),
            $page->getStoreIds()
        );

        $storeUrlKeys = [];
        foreach ($page->storeUrlKeyMap() as $storeId => $urlKey) {
            if (isset($storeCodeById[$storeId]) && $urlKey !== $page->getUrlKey()) {
                $storeUrlKeys[] = $storeCodeById[$storeId] . '=' . $urlKey;
            }
        }

        $row = [
            LandingPageInterface::URL_KEY => (string) $page->getUrlKey(),
            LandingPageInterface::TITLE => (string) $page->getTitle(),
            LandingPageInterface::HEADING => (string) $page->getHeading(),
            LandingPageInterface::IS_ACTIVE => $page->getIsActive() ? '1' : '0',
            self::STORE_CODES => $this->join(array_filter($storeCodes, static fn (string $code): bool => $code !== '')),
            self::STORE_URL_KEYS => $this->join($storeUrlKeys),
            LandingPageInterface::LAYOUT => (string) $page->getLayout(),
            LandingPageInterface::DISPLAY_MODE => $page->getDisplayMode(),
            LandingPageInterface::CONTENT => (string) $page->getContent(),
            LandingPageInterface::SKU_LIST => $this->join($this->split((string) $page->getSkuList())),
            self::HUB_PAGES => $this->join($hubUrlKeys),
            LandingPageInterface::HUB_TITLE => (string) $page->getHubTitle(),
            LandingPageInterface::ROBOTS => $page->getRobots(),
            LandingPageInterface::CANONICAL_MODE => $page->getCanonicalMode(),
            LandingPageInterface::CANONICAL_URL => (string) $page->getCanonicalUrl(),
            LandingPageInterface::META_TITLE => (string) $page->getMetaTitle(),
            LandingPageInterface::META_DESCRIPTION => (string) $page->getMetaDescription(),
            LandingPageInterface::META_KEYWORDS => (string) $page->getMetaKeywords(),
            LandingPageInterface::ACTIVE_FROM => (string) $this->campaignTime->toStoreTime($page->getActiveFrom()),
            LandingPageInterface::ACTIVE_TO => (string) $this->campaignTime->toStoreTime($page->getActiveTo()),
            LandingPageInterface::WINDOW_REDIRECT_TYPE => (string) $page->getWindowRedirectType(),
            LandingPageInterface::WINDOW_REDIRECT_TARGET => (string) $page->getWindowRedirectTarget(),
        ];

        foreach ($this->columnProviders as $provider) {
            $row += $provider->fromPage($page);
        }

        return $row;
    }

    /**
     * The hub column as default URL keys, normalised and without blanks.
     *
     * @param array<string, mixed> $row
     * @return string[]|null null when the file has no hub column
     */
    public function hubKeys(array $row): ?array
    {
        if (!array_key_exists(self::HUB_PAGES, $row)) {
            return null;
        }

        return array_values(array_filter(
            array_map(fn (string $key): string => $this->urlKey->normalise($key), $this->split($row[self::HUB_PAGES])),
            static fn (string $key): bool => $key !== ''
        ));
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, string>
     */
    private function enumErrors(array $row): array
    {
        $errors = [];

        $isActive = trim((string) ($row[LandingPageInterface::IS_ACTIVE] ?? '1'));
        if (!in_array($isActive, ['0', '1'], true)) {
            $errors[LandingPageInterface::IS_ACTIVE] = (string) __('"is_active" must be 1 or 0.');
        }

        $choices = [
            LandingPageInterface::DISPLAY_MODE => self::DISPLAY_MODES,
            LandingPageInterface::CANONICAL_MODE => self::CANONICAL_MODES,
        ];
        foreach ($choices as $column => $allowed) {
            if (array_key_exists($column, $row) && !in_array((string) $row[$column], $allowed, true)) {
                $errors[$column] = (string) __('"%1" must be one of: %2.', $column, implode(', ', $allowed));
            }
        }

        $type = trim((string) ($row[LandingPageInterface::WINDOW_REDIRECT_TYPE] ?? ''));
        if (!in_array($type, ['', '301', '302'], true)) {
            $errors[LandingPageInterface::WINDOW_REDIRECT_TYPE] =
                (string) __('"window_redirect_type" must be 301, 302 or empty.');
        }

        return $errors;
    }

    /**
     * @param array<string, int> $storeIdByCode
     */
    private function storeUrlKeysError(string $cell, array $storeIdByCode): ?string
    {
        foreach ($this->split($cell) as $pair) {
            [$code, $key] = array_pad(explode('=', $pair, 2), 2, '');
            if ($code === self::ALL_STORE_VIEWS || !isset($storeIdByCode[$code])) {
                return (string) __('"store_url_keys" expects store view code=url key pairs, got "%1".', $pair);
            }
            if ($this->urlKey->normalise($key) === '') {
                return (string) __('"store_url_keys" has no URL key for "%1".', $code);
            }
        }

        return null;
    }

    /**
     * @param array<string, int> $storeIdByCode
     * @return array<int, string>
     */
    private function parseStoreUrlKeys(string $cell, array $storeIdByCode): array
    {
        $keys = [];
        foreach ($this->split($cell) as $pair) {
            [$code, $key] = array_pad(explode('=', $pair, 2), 2, '');
            if (isset($storeIdByCode[$code])) {
                $keys[$storeIdByCode[$code]] = $key;
            }
        }

        return $keys;
    }

    /**
     * @return string[]
     */
    private function split(mixed $cell): array
    {
        return array_values(array_filter(
            array_map('trim', explode(self::LIST_SEPARATOR, str_replace("\n", self::LIST_SEPARATOR, (string) $cell))),
            static fn (string $part): bool => $part !== ''
        ));
    }

    /**
     * @param string[] $parts
     */
    private function join(array $parts): string
    {
        return implode(self::LIST_SEPARATOR, $parts);
    }
}
