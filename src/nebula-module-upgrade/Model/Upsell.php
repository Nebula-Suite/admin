<?php

declare(strict_types=1);

namespace Nebula\Upgrade\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Nebula\Core\Model\Edition;

/**
 * Pro-awareness for the FREE admin theme: produces the copy/CTA for a paid feature. The single
 * home for "this is a Nebula Pro feature" messaging, so the upsell is configurable (white-label
 * for resellers) and reusable across surfaces instead of being hardcoded per call site.
 *
 * Every prompt is off on a Pro install ({@see Edition::isPro()}), so nothing here has to say
 * which features are installed. Implements ArgumentInterface so it can be injected into renderers or used directly in templates.
 */
class Upsell implements ArgumentInterface
{
    private const XML_ENABLED = 'nebula_upgrade/upsell/enabled';
    private const XML_CTA_URL = 'nebula_upgrade/upsell/cta_url';
    private const XML_CTA_LABEL = 'nebula_upgrade/upsell/cta_label';
    private const XML_MESSAGE = 'nebula_upgrade/upsell/message';

    private const DEFAULT_CTA_LABEL = 'Upgrade to Nebula Pro';
    private const DEFAULT_CTA_URL = 'https://qoliber.com/nebula-pro';

    /** Per-feature default copy. The global config message (if set) overrides the message line. */
    private const FEATURE_DEFAULTS = [
        'ai_translate' => [
            'title' => 'Translate with AI',
            'message' => "Automatically translate this field into the store view's language. "
                . 'AI translation is part of Nebula Pro.',
        ],
        'canonical_hreflang' => [
            'title' => 'Canonical & hreflang',
            'message' => 'Extend the free store locale hreflang with the translated CMS graph, per store URL '
                . 'keys and filter path hreflang, plus per-store canonical links. Canonical & hreflang '
                . 'is part of Nebula Pro.',
        ],
        'category_hero' => [
            'title' => 'Category Hero',
            'message' => 'Replace the category image with a rich hero banner, edited visually. '
                . 'Category Hero is part of Nebula Pro.',
        ],
        'cms' => [
            'title' => 'Nebula Content',
            'message' => 'Author pages and blocks on a full-screen live-view canvas with a clean '
                . 'content tree. Nebula Content is part of Nebula Pro.',
        ],
        'cms_frontend' => [
            'title' => 'Nebula Content on the storefront',
            'message' => 'Render Nebula Content pages and blocks on the storefront. The storefront '
                . 'renderer is part of Nebula Pro.',
        ],
        'dashboard' => [
            'title' => 'Customizable Dashboard',
            'message' => 'Build the admin dashboard from drag-and-drop, resizable widgets. The '
                . 'customizable dashboard is part of Nebula Pro.',
        ],
        'email_block_builder' => [
            'title' => 'Email Block Builder',
            'message' => 'Compose transactional emails from blocks, with per-store brand settings '
                . 'and pre-send checks. The email block builder is part of Nebula Pro.',
        ],
        'find_pro' => [
            'title' => 'Search Analytics',
            'message' => 'See which searches find nothing and which are most common, with a trend per '
                . 'term, and switch on smart filters in layered navigation. Search analytics is part '
                . 'of Nebula Pro.',
        ],
        'image' => [
            'title' => 'Nebula Image',
            'message' => 'Serve on-the-fly optimized WebP/AVIF images, and manage media with a '
                . 'non-destructive editor and focal points. Nebula Image is part of Nebula Pro.',
        ],
        'landing_page_pro' => [
            'title' => 'Landing Pages with Nebula Content',
            'message' => 'Give campaign pages the content canvas, version history, scheduled '
                . 'publishing and per-store content. This landing page surface is part of '
                . 'Nebula Pro.',
        ],
        'menu_manager' => [
            'title' => 'Menu Manager',
            'message' => 'Build storefront menus visually in the Nebula admin. The menu manager '
                . 'is part of Nebula Pro.',
        ],
        'merchandiser_pro' => [
            'title' => 'Automated Merchandising',
            'message' => 'Let an ordering strategy (bestsellers, most viewed, newest, stock, price or '
                . 'attribute) compute the order of the category. '
                . 'Automated merchandising is part of Nebula Pro.',
        ],
        'product_label_pro' => [
            'title' => 'Labels by Conditions',
            'message' => 'Show a product label on every product that matches a rule, kept up to '
                . 'date as the catalogue changes. Labels by conditions are part of Nebula Pro.',
        ],
        'smart_categories' => [
            'title' => 'Smart Categories',
            'message' => 'Let a rule fill a category with the products that match it, and keep it '
                . 'current as the catalogue changes. Smart categories are part of Nebula Pro.',
        ],
        'translate' => [
            'title' => 'Content Translation',
            'message' => 'Translate CMS pages and blocks per store view, with completeness '
                . 'tracking and a review gate. Content translation is part of Nebula Pro.',
        ],
    ];

    /**
     * The GROUPS order is the order of the "Free vs Pro" screen.
     */
    private const GROUPS = [
        'content' => 'Content and translation',
        'catalog' => 'Catalog and merchandising',
        'media' => 'Media',
        'admin' => 'Admin experience',
        'email' => 'Email',
        'seo' => 'Search engines',
    ];

    /**
     * What the catalogue screen shows beyond the dialog copy: where in the admin the feature
     * appears, what a merchant actually gets, and which group it belongs to. `foldsInto` names a
     * feature this one is listed under rather than beside, for a package a merchant buys as part
     * of another.
     */
    private const FEATURE_DETAILS = [
        'cms' => [
            'group' => 'content',
            'surface' => 'Content > Pages and Blocks',
            'highlights' => [
                'Build a page from a component tree on a full-screen canvas, with a real storefront '
                    . 'preview beside it as you work.',
                'Content is stored as plain JSON rather than PageBuilder markup, versioned per store '
                    . 'view, with scheduled publishing.',
                'Per-store overrides, widget and variable pickers, and editor skins.',
            ],
        ],
        'cms_frontend' => [
            'group' => 'content',
            'surface' => 'Storefront',
            'foldsInto' => 'cms',
            'highlights' => [
                'Renders the stored content tree on the storefront, for pages and for blocks.',
            ],
        ],
        'translate' => [
            'group' => 'content',
            'surface' => 'Content editor > Translate panel',
            'highlights' => [
                'Translate pages and blocks per store view from inside the editor.',
                'Completeness tracking and a review-then-approve gate, so a half-finished '
                    . 'translation cannot go live by accident.',
                'No second copy of the content: it uses the per-store-view versions Nebula Content '
                    . 'already stores.',
            ],
        ],
        'ai_translate' => [
            'group' => 'content',
            'surface' => 'Content editor > Translate panel',
            // The dialog's message addresses the field it opens over ("translate THIS field"),
            // which reads as a non sequitur on a screen that is not over anything.
            'summary' => 'Machine-translate content into a store view\'s language from inside the '
                . 'Translate panel, through your own provider key.',
            'highlights' => [
                'A "Translate with AI" action beside the manual one.',
                'Bring your own key. Claude and DeepL ship today; another provider is one class and '
                    . 'one configuration entry.',
                'Machine translations save through the same path as manual ones, so status and '
                    . 'completeness stay correct.',
            ],
        ],
        'landing_page_pro' => [
            'group' => 'content',
            'surface' => 'Content > Landing Pages',
            'highlights' => [
                'Campaign pages get the same content canvas as CMS pages.',
                'Every save becomes a published version, so history and restore have something to '
                    . 'show.',
                'Scheduled publishing and per-store settings apply to landing pages too.',
            ],
        ],
        'menu_manager' => [
            'group' => 'content',
            'surface' => 'Content > Menu Manager',
            'highlights' => [
                'Build storefront menus visually, nested up to three levels.',
                'Searchable pickers for categories, pages and blocks, and unfinished changes survive '
                    . 'a closed tab.',
                'A quick-start wizard and CLI commands populate a menu from categories or pages.',
            ],
        ],
        'category_hero' => [
            'group' => 'catalog',
            'surface' => 'Catalog > Categories',
            'highlights' => [
                'A second content body on the category, edited on the Nebula Content canvas and '
                    . 'restricted to hero components.',
                'The storefront renders it where the plain category image used to be.',
                'Off until you enable it, and it never appears as a stray tab on the category form.',
            ],
        ],
        'merchandiser_pro' => [
            'group' => 'catalog',
            'surface' => 'Catalog > Categories > Products in Category',
            'highlights' => [
                'Let a strategy order the whole category instead of dragging products by hand.',
                'Six strategies ship: bestsellers, most viewed, newest, stock, price and any product '
                    . 'attribute.',
                'The free manual ordering keeps working exactly as it does now.',
            ],
        ],
        'smart_categories' => [
            'group' => 'catalog',
            'surface' => 'Catalog > Categories > Smart category',
            'highlights' => [
                'A rule on the category form picks the products: a condition tree, a sort and a cap.',
                'Rule only, or rule plus the products you assigned by hand.',
                'Membership refreshes as products, prices and stock change, and a Rule badge shows '
                    . 'in the merchandiser.',
            ],
        ],
        'product_label_pro' => [
            'group' => 'catalog',
            'surface' => 'Catalog > Product Labels',
            'highlights' => [
                'A "Products matching conditions" choice beside picked by hand, New, Sale and Out of '
                    . 'stock, with the same rule editor as smart categories.',
                'An index kept fresh as products, prices, stock and category assignments change, so '
                    . 'the storefront never evaluates a rule.',
                'Store views, customer groups, dates and stacking work as for every other label.',
            ],
        ],
        'find_pro' => [
            'group' => 'seo',
            'surface' => 'Reports > Marketing',
            'highlights' => [
                'Top Search Terms and Searches With No Results reports, with a trend page per term. '
                    . 'Switch on search recording in the configuration; searches are recorded anonymously.',
                'A dashboard widget for the searches that found nothing in the last 7 days.',
                'Smart filters (New, On sale, Discount %, In stock) in layered navigation, '
                    . 'switched on in the configuration.',
            ],
        ],
        'image' => [
            'group' => 'media',
            'surface' => 'Media, and every storefront image',
            'highlights' => [
                'Resizes and re-encodes on the fly, serves WebP and AVIF, and caches the results on '
                    . 'disk.',
                'A responsive srcset helper for the storefront.',
                'Fixes the uploads and thumbnails core refuses: WebP and AVIF through the media '
                    . 'picker, and thumbnails in media subfolders.',
            ],
        ],
        'dashboard' => [
            'group' => 'admin',
            'surface' => 'Dashboard',
            'highlights' => [
                'Drag-and-drop, resizable widgets, with the arrangement stored per admin user.',
                'Nineteen widgets ship with it.',
                'Drag and resize are separately switchable, so one fixed layout for everyone is a '
                    . 'setting rather than a rewrite.',
            ],
        ],
        'email_block_builder' => [
            'group' => 'email',
            'surface' => 'Marketing > Email Builder, and Email Header & Footer',
            'highlights' => [
                'Compose a transactional email out of blocks and drag them into order.',
                'One page that edits the shared header and footer together, and resets either back to '
                    . 'the theme default.',
                'Brand and chrome settings, and a map of which template each setting sends.',
            ],
        ],
        'canonical_hreflang' => [
            'group' => 'seo',
            'surface' => 'Stores > Configuration, and the editor\'s Page Settings panel',
            'highlights' => [
                'Beyond the free store locale hreflang: alternates for translated CMS pages, built from '
                    . 'the translation registry, so translated pages need no manual grouping.',
                'Per store URL keys and filter path hreflang for category filters.',
                'A per-store canonical on CMS pages, which core leaves missing.',
                'A per-store canonical override and an exclude-from-hreflang toggle per page.',
            ],
        ],
    ];

    /**
     * @param array<string, array{title?: string, message?: string}> $featureDefaults per-feature copy
     */
    public function __construct(
        private readonly Edition $edition,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly array $featureDefaults = []
    ) {
    }

    /**
     * Whether upsell affordances should be shown at all: never on a Pro install, and not when a
     * reseller has suppressed every Pro prompt with the one toggle.
     */
    public function isMarketingEnabled(): bool
    {
        return !$this->edition->isPro() && $this->scopeConfig->isSetFlag(self::XML_ENABLED);
    }

    /**
     * The upsell payload for a feature: what to show when the feature is locked. `enabled`
     * reflects the global toggle; callers should not render an affordance when it is false.
     *
     * @return array{enabled: bool, title: string, message: string, ctaLabel: string, ctaUrl: string}
     */
    public function getUpsell(string $featureKey): array
    {
        $defaults = array_merge(self::FEATURE_DEFAULTS, $this->featureDefaults)[$featureKey]
            ?? ['title' => 'Nebula Pro feature', 'message' => ''];

        $message = (string) $this->scopeConfig->getValue(self::XML_MESSAGE);

        return [
            'enabled' => $this->isMarketingEnabled(),
            'title' => $defaults['title'],
            'message' => $message !== '' ? $message : $defaults['message'],
            'ctaLabel' => $this->getCtaLabel(),
            'ctaUrl' => $this->getCtaUrl(),
        ];
    }

    /**
     * The reseller's own wording, or '' when none is configured. It replaces the per-feature line
     * in the dialog; the catalogue screen leads with it instead, because the same sentence under
     * eleven different features says nothing about any of them.
     */
    public function getMessageOverride(): string
    {
        return (string) $this->scopeConfig->getValue(self::XML_MESSAGE);
    }

    /**
     * The label on the upgrade button. A reseller's own wording wins; an empty configured value
     * does not, because Magento returns '' both for a path nobody set and for one a merchant
     * cleared.
     */
    public function getCtaLabel(): string
    {
        $configured = (string) $this->scopeConfig->getValue(self::XML_CTA_LABEL);

        return $configured !== '' ? $configured : self::DEFAULT_CTA_LABEL;
    }

    /**
     * Where the upgrade button points. A reseller sends it at their own sales page.
     */
    public function getCtaUrl(): string
    {
        $configured = (string) $this->scopeConfig->getValue(self::XML_CTA_URL);

        return $configured !== '' ? $configured : self::DEFAULT_CTA_URL;
    }

    /**
     * Every catalogued Pro feature, in screen order, with what it adds. Features that fold into another one are returned inside that feature's
     * `includes` rather than as entries of their own: a merchant buys Nebula Content and its
     * storefront renderer together, and two cards saying so read as two products.
     *
     * The generic-fallback entry `getUpsell()` returns for an unknown key cannot appear here,
     * because this reads the catalogue rather than a caller's key.
     *
     * @return list<array{
     *     key: string,
     *     title: string,
     *     message: string,
     *     surface: string,
     *     group: string,
     *     groupLabel: string,
     *     highlights: list<string>,
     *     includes: list<array{key: string, title: string, message: string}>
     * }>
     */
    public function getCatalogue(): array
    {
        $entries = [];
        foreach (self::FEATURE_DETAILS as $key => $details) {
            $entries[$key] = $this->catalogueEntry($key, $details);
        }

        foreach (self::FEATURE_DETAILS as $key => $details) {
            $parent = $details['foldsInto'] ?? null;
            if ($parent === null || !isset($entries[$parent])) {
                continue;
            }

            $folded = $entries[$key];
            $entries[$parent]['includes'][] = [
                'key' => $folded['key'],
                'title' => $folded['title'],
                'message' => $folded['message'],
            ];
            unset($entries[$key]);
        }

        $order = array_keys(self::GROUPS);
        $catalogue = array_values($entries);
        usort(
            $catalogue,
            static fn (array $a, array $b): int
                => array_search($a['group'], $order, true) <=> array_search($b['group'], $order, true)
        );

        return $catalogue;
    }

    /**
     * @param array{
     *     group: string,
     *     surface: string,
     *     highlights: list<string>,
     *     summary?: string,
     *     foldsInto?: string
     * } $details
     * @return array<string, mixed>
     */
    private function catalogueEntry(string $key, array $details): array
    {
        $copy = array_merge(self::FEATURE_DEFAULTS, $this->featureDefaults)[$key] ?? [];

        return [
            'key' => $key,
            'title' => $copy['title'] ?? $key,
            'message' => $details['summary'] ?? $copy['message'] ?? '',
            'surface' => $details['surface'],
            'group' => $details['group'],
            'groupLabel' => self::GROUPS[$details['group']] ?? $details['group'],
            'highlights' => $details['highlights'],
            'includes' => [],
        ];
    }
}
