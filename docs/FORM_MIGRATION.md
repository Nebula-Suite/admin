# Form Runtime Migration — Old → Unified

Phase 1 collapsed the SimpleForm (direct HTML POST with hidden inputs) and
EavForm (Alpine model store) runtimes into a single contract. Every Nebula
form, Simple or EAV, is now driven by the Alpine `nebulaModels` store.

This page is the one-screen rosetta.

## Contract

Every field is an Alpine `nebulaField_<type>` component. On `init()` it
registers itself with `Alpine.store('nebulaModels')`; on form submit the
store's `serializeAll(form)` walks every registered model, calls
`serialize()`, and injects a `<input type="hidden">` per returned pair.

What this means in practice:

- **Templates emit ZERO hidden inputs for business data.** Only `form_key`,
  `nebula_form_id`, and opt-in route markers (`settings.hiddenFields`) are
  hidden inputs.
- **Validation runs in one place:** `Nebula.validateForm(form)` from
  `nebula-validate.js`, driven by `data-validate` attributes. JS field
  components carry no rule definitions.
- **The generic `nebula/form/save` controller is gone.** Every form
  declares its own `settings.saveUrl` pointing at a module-specific
  controller.

## Before → After (10 lines each)

### SimpleForm, old

```php
<input type="hidden" name="customer_group_code"
       value="<?= $block->escapeHtmlAttr($block->getFieldValue('customer_group_code')) ?>">

<input type="text" name="customer_group_code"
       value="<?= $block->escapeHtmlAttr($block->getFieldValue('customer_group_code')) ?>"
       data-validate="required"
       data-validate-label="Group Name">
```

### SimpleForm, new

```php
<?php $config = json_encode([
    'fieldName' => $block->getFieldNamer()->name('customer_group_code'),
    'value' => (string) $block->getFieldValue('customer_group_code'),
    'required' => true,
]); ?>
<div x-data="nebulaField_text(<?= htmlspecialchars($config, ENT_QUOTES) ?>)">
    <input type="text" x-model="value"
           data-validate="required" data-validate-label="Group Name">
</div>
```

The user owns nothing they used to — no name attribute, no hidden mirror,
no duplicate state. The `value` round-trips through `Alpine.store('nebulaModels')`
and gets serialized to `customer_group_code` on submit.

## EAV forms

EAV forms use the same contract. Field rendering is centralized in the
`EavFieldRenderer` service; the layout tree is walked by `LayoutTreeRenderer`.
Individual templates don't loop anymore — they compose:

```php
<?= $block->getLayoutTreeRenderer()->render(
    $block, $block->getLayoutTree(), $block->getLayout()
) ?>
```

For product forms with a `settings.fieldPrefix: "product"`, field names
automatically become `product[sku]`, `product[name]`, etc. via
`FieldNamer::name($code, $prefix)`.

## Checklist when porting a form

1. Delete any `<input type="hidden" name="<businessField>">` from the template.
2. Switch each input to `x-data="nebulaField_<type>({ fieldName, value, ... })"` + `x-model="value"`.
3. Replace ad-hoc `$prefix . '[' . $code . ']'` with `$block->getFieldNamer()->name($code, $prefix)`.
4. Ensure the form JSON declares `settings.saveUrl` — no generic fallback anymore.
5. Ensure validation rules live only on `data-validate` attributes, not in JS.

## Module-specific save controllers

Every existing form already points `settings.saveUrl` at its module's own
controller:

| Form | saveUrl |
|---|---|
| customer_group_edit | `customer/group/save` |
| product_attribute_edit | `catalog/product_attribute/save` |
| catalog_category_edit | `catalog/category/save` |
| catalog_product_edit | `catalog/product/save` |
| customer_edit | `customer/index/save` |
| cms_page_edit | `cms/page/save` |
| cms_block_edit | `cms/block/save` |
| catalog_rule_edit | `catalog_rule/promo_catalog/save` |
| sales_rule_edit | `sales_rule/promo_quote/save` |
| tax_rule_edit | `tax/rule/save` |
| admin_user_edit | `adminhtml/user/save` |
| url_rewrite_edit | `adminhtml/url_rewrite/save` |
| email_template_edit | `adminhtml/email_template/save` |
| store_group_edit | `adminhtml/system_store/save` |
| store_view_edit | `adminhtml/system_store/save` |
| store_website_edit | `adminhtml/system_store/save` |

If you need a brand-new form and don't yet have a Magento controller for
it, write one first. Nebula does not ship a generic save path.

## What got deleted

- `Nebula/Form/Controller/Adminhtml/Form/Save.php` — generic dead
  controller expecting `dataSource.repository` (0 JSONs used it).
- `Nebula/Form/Controller/Adminhtml/Form/Load.php` — unused JSON
  fetch endpoint.
- `Nebula/Form/Controller/Adminhtml/Form/Validate.php` — server-side
  ajax validator endpoint; validation is client-side (one validator) with
  Magento's usual server-side re-validation in module controllers.
- `Nebula/Form/Model/Validator.php` and
  `Nebula/Form/Api/V1/FieldValidatorInterface.php` — consumed only by
  the dead Validate controller.
- `Nebula/Form/etc/adminhtml/routes.xml` — the only route was
  `nebula/form/*`, all dead.
- Duplicate validation rule sets from `nebula-component.js` and
  `nebula-form.js` (rules live in `nebula-validate.js` only).
