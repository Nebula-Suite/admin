<?php

declare(strict_types=1);

namespace Nebula\Theme\Block\Adminhtml\Product;

use Magento\Catalog\Helper\Product\Edit\Action\Attribute as AttributeHelper;
use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\View\Element\Template\Context;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Component\Api\V1\DefinitionResolverInterface;
use Nebula\Component\Api\V1\SnippetResolverInterface;
use Nebula\Component\Model\DataProviderResolver;
use Nebula\Form\Block\EavForm;
use Nebula\Form\Model\Eav\AttributeGroupLoader;
use Nebula\Form\Model\Eav\AttributeGroupRenderer;
use Nebula\Form\Model\Eav\LayoutAttributeCollector;
use Nebula\Form\Model\Field\CmsBlockOptionScope;
use Nebula\Form\Model\Field\EavFieldRenderer;
use Nebula\Form\Model\Field\EavFieldResolver;
use Nebula\Form\Model\Field\EavFieldTypeMapper;
use Nebula\Form\Model\FieldNamer;
use Nebula\Form\Model\Form\CustomButtonResolver;
use Nebula\Form\Model\Form\HiddenInputResolver;
use Nebula\Form\Model\Form\LayoutTreeRenderer;
use Nebula\Form\Model\Form\SectionRenderer;
use Nebula\Theme\Model\Product\BulkAttributeSaver;
use Nebula\Theme\Model\Product\BulkInventoryFields;
use Nebula\Theme\Model\Product\BulkOfferedAttributes;
use Nebula\Theme\Model\Product\BulkSelectionFingerprint;

/**
 * The bulk "Update Attributes" form (issue #316).
 *
 * An EAV form whose field list is not an attribute set but the stock
 * intersection: every non-unique attribute present in ALL selected products'
 * attribute sets, minus core's exclusions, minus attributes whose `apply_to`
 * excludes a selected product's type. All of that lives in core's
 * {@see AttributeHelper}, which also holds the selection (put in the backend
 * session by core's Edit controller, the page this block mounts on).
 */
class BulkAttributeForm extends EavForm
{
    /** @var array<string, AbstractAttribute|null> */
    private array $attributeClones = [];

    /**
     * @param array<string, mixed> $data
     * @SuppressWarnings(PHPMD.ExcessiveParameterList)
     */
    public function __construct(
        Context $context,
        DefinitionResolverInterface $definitionResolver,
        SnippetResolverInterface $snippetResolver,
        DataProviderResolver $dataProviderResolver,
        FormKey $formKey,
        FieldNamer $fieldNamer,
        EavFieldRenderer $fieldRenderer,
        LayoutTreeRenderer $layoutTreeRenderer,
        AttributeGroupLoader $attributeGroupLoader,
        AttributeGroupRenderer $attributeGroupRenderer,
        LayoutAttributeCollector $layoutAttributeCollector,
        EavFieldResolver $fieldResolver,
        EavFieldTypeMapper $fieldTypeMapper,
        HiddenInputResolver $hiddenInputResolver,
        SectionRenderer $sectionRenderer,
        CustomButtonResolver $customButtonResolver,
        CmsBlockOptionScope $cmsBlockOptionScope,
        private readonly AttributeHelper $attributeHelper,
        private readonly BulkOfferedAttributes $offeredAttributes,
        private readonly StoreManagerInterface $storeManager,
        private readonly BulkAttributeSaver $bulkAttributeSaver,
        private readonly BulkInventoryFields $inventoryFields,
        private readonly BulkSelectionFingerprint $selectionFingerprint,
        array $data = []
    ) {
        parent::__construct(
            $context,
            $definitionResolver,
            $snippetResolver,
            $dataProviderResolver,
            $formKey,
            $fieldNamer,
            $fieldRenderer,
            $layoutTreeRenderer,
            $attributeGroupLoader,
            $attributeGroupRenderer,
            $layoutAttributeCollector,
            $fieldResolver,
            $fieldTypeMapper,
            $hiddenInputResolver,
            $sectionRenderer,
            $customButtonResolver,
            $cmsBlockOptionScope,
            $data
        );
    }

    /**
     * The Advanced Inventory fields this screen offers; the save controller reads the same list.
     *
     * @return array<string, array{label: string, input: string, useConfig: ?string, options: array<string, string>, configDefault: string}>
     */
    public function getInventoryFields(): array
    {
        return $this->inventoryFields->all();
    }

    /**
     * The attributes this screen offers. The filter lives in
     * {@see BulkOfferedAttributes}, which the save controller reads too, so
     * what renders and what saves cannot drift apart.
     *
     * @return AbstractAttribute[]
     */
    public function getSharedAttributes(): array
    {
        return array_values($this->offeredAttributes->all());
    }

    /**
     * A bulk edit must allow leaving any field untouched, so no attribute may
     * demand a value here, however required it is on the product form. The
     * clone keeps the shared EavConfig instance intact; only this page's
     * rendering sees the relaxed flag. Whatever IS ticked is still validated
     * by the save controller through the attribute backends.
     */
    public function getAttribute(string $attributeCode): ?AbstractAttribute
    {
        if (array_key_exists($attributeCode, $this->attributeClones)) {
            return $this->attributeClones[$attributeCode];
        }

        // The offered list already holds every offered attribute loaded, so
        // resolving there first spares one EavConfig round trip per field;
        // the parent path stays for anything the shell asks about that this
        // screen does not offer.
        $attribute = $this->offeredAttributes->byCode($attributeCode) ?? parent::getAttribute($attributeCode);
        if ($attribute !== null && $attribute->getIsRequired()) {
            $attribute = clone $attribute;
            $attribute->setIsRequired(false);
        }

        return $this->attributeClones[$attributeCode] = $attribute;
    }

    /**
     * The helper has already applied stock's applicability rules across the
     * whole selection; the parent's per-entity check would judge against the
     * empty entity data this page has and drop type-gated fields wrongly.
     */
    public function isFieldApplicable(string $attributeCode): bool
    {
        return true;
    }

    public function getSelectedProductCount(): int
    {
        $productIds = $this->attributeHelper->getProductIds();

        return is_array($productIds) ? count($productIds) : 0;
    }

    public function getSelectedStoreId(): int
    {
        return (int) $this->attributeHelper->getSelectedStoreId();
    }

    public function getSelectedStoreName(): string
    {
        $storeId = $this->getSelectedStoreId();
        if ($storeId === 0) {
            return (string) __('All Store Views');
        }

        try {
            return (string) $this->storeManager->getStore($storeId)->getName();
        } catch (\Exception) {
            return (string) $storeId;
        }
    }

    public function isSingleStoreMode(): bool
    {
        return $this->storeManager->isSingleStoreMode();
    }

    /**
     * @return \Magento\Store\Api\Data\WebsiteInterface[]
     */
    public function getWebsites(): array
    {
        return array_values($this->storeManager->getWebsites());
    }

    public function getSyncThreshold(): int
    {
        return $this->bulkAttributeSaver->getSyncThreshold();
    }

    /**
     * Whether THIS selection saves synchronously — delegated to the saver's
     * own path decision so the banner and the save can never disagree.
     */
    public function savesSynchronously(): bool
    {
        return $this->bulkAttributeSaver->pathFor($this->getSelectedProductCount())
            === BulkAttributeSaver::PATH_SYNC;
    }

    /**
     * The save URL, carrying the fingerprint of the selection this page was rendered for.
     *
     * @return string
     */
    public function getSaveUrl(): string
    {
        $productIds = $this->attributeHelper->getProductIds();
        $url = parent::getSaveUrl();

        return $url . (str_contains($url, '?') ? '&' : '?') . http_build_query([
            BulkSelectionFingerprint::PARAM => $this->selectionFingerprint->of(is_array($productIds) ? $productIds : []),
        ]);
    }
}
