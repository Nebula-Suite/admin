# Nebula Form Definition

> Generated from `code/Nebula/Component/schemas/form.schema.json` by `bin/magento nebula:generate:schema-docs`.
> Do not edit by hand — re-run the generator instead.

Declarative schema for a Nebula admin form (non-EAV). Files live at view/adminhtml/form/<id>.json. EAV forms (`type: eav`) use form-eav.schema.json instead. A file MAY be a `base` (contains `id`) or an `overlay` fragment merged onto the base.

## Root object

| Property | Type | Required | Default | Description |
|---|---|---|---|---|
| `acl` | `string` | no | — | ACL resource. Magento ACL resource required to access the form. Pattern: `^[A-Za-z0-9_]+::[A-Za-z0-9_:-]+$`. |
| `context` | `object` | no | — | Evaluator context. Extra keys merged over the definition itself when `if`/`then`/`else` branches are evaluated (ConditionalBranchResolver::buildContext). Free-form. |
| `dataSource` | `dataSource` | no | — | Data source. Form data provider. |
| `fieldsets` | `fieldsets` | no | — | Fieldsets. Map of fieldset_id -> fieldset definition. Use for classic column-based forms. Mutually exclusive with `layout`. |
| `hiddenFields` | `object` | no | — | Hidden fields. Map of name -> static value rendered as <input type="hidden"> alongside the form. |
| `id` | `string` | no | — | Form identifier. Unique snake_case identifier. Base files MUST set this and it MUST match the file name (without .json). Overlay files MUST omit it. Pattern: `^[a-z][a-z0-9_]*$`. |
| `layout` | `layout` | no | — | Layout tree. Tree of layout nodes (row/column/section/tabs). Use for complex multi-row layouts. Mutually exclusive with `fieldsets`. |
| `replaces` | *(union — see schema)* | no | — | Legacy block name(s). Legacy layout block name(s) this form supersedes and removes. May be one block, or several (e.g. a tabs block plus its JS block). Block names vary in convention — dots, dashes and underscores all occur (e.g. adminhtml.user.edit.tabs, tax-rate-form). |
| `replacesClass` | *(union — see schema)* | no | — | Legacy block class name(s). Legacy block CLASS name(s) this form supersedes, for controllers that create the block with no name (createBlock(Foo::class)). Those get a generated name such as system\Design\Edit_0, which depends on an increment counter and so cannot be matched by `replaces`. Matched with instanceof at render time. |
| `route` | *(union — see schema)* | no | — | Admin route. Admin action name(s) this form mounts on. May be one route or several (e.g. both the edit and new actions). |
| `routeWhen` | `object` | no | — | Route guard. Narrows the route(s) above to the requests this form owns, for controllers where a full-action-name is not an identity. Core's EditWebsite and EditGroup forward to editStore, so three entity types share one action name and are told apart by the store_type they left in the registry; URL rewrite picks one of four edit blocks off request params. Several forms may declare the same route as long as each guards it differently; the most specific match wins and an unguarded form is the fallback. Every entry must hold. A value is a scalar the key must equal, null for a key that must be ABSENT (mirroring Request::has(), so ?product= counts as present), or true for a key that must be present with any value. |
| `saveHandler` | `string` | no | — | Save handler alias. Alias registered in SaveHandlerRegistry that owns persistence for this form instead of the dataSource repository (SavePipeline::save). Pattern: `^[a-z][a-z0-9_.-]*$`. |
| `settings` | `formSettings` | no | — | Form settings |

## Definitions

### `baseOrOverlay`

*(no named properties)*

### `condition`

**Request condition**

*(no named properties)*

### `dataSource`

**Form data source**

A data provider alias plus provider-specific config (typically an identifier request param).

| Property | Type | Required | Default | Description |
|---|---|---|---|---|
| `config` | `object` | no | — | Provider config. Free-form map forwarded to the provider. Well-known: identifierParam. |
| `model` | `string` | no | — | Model FQCN. For the default save path: the class instantiated for a new entity (no entityId) before the repository saves it. |
| `provider` | `string` | yes | — | Form provider alias. Alias registered in DataProviderRegistry (e.g. catalog.product.form). FQCNs are rejected — register an alias in etc/di.xml. Pattern: `^[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*)*$`. |
| `repository` | `string` | no | — | Repository FQCN. For the default save path (SavePipeline::saveViaRepository): the class whose getById()/save() persist the entity when no saveHandler is declared. |

### `field`

**Field**

| Property | Type | Required | Default | Description |
|---|---|---|---|---|
| `$remove` | const `true` | no | — | Remove flag. Overlay-only: removes this field from the merged definition. |
| `colspan` | `integer` | no | — | Column span. How many columns this field spans in a multi-column fieldset. Min: 1. Max: 4. |
| `default` | `string`\|`number`\|`boolean`\|`null` | no | — | Default value. Initial value when the field is not populated from the data source. |
| `defaultConfig` | `string` | no | — | Default from store config. EAV forms only. A store config path whose value seeds a new record, ahead of the attribute default. |
| `disableOnEdit` | `boolean` | no | — | Disable on edit. If true, the field is rendered disabled when editing an existing entity. A disabled control is NOT submitted — use `readonlyOnEdit` instead when the save controller reads the value out of the POST. |
| `disabled` | `boolean` | no | — | Disabled. Render the control disabled in every mode. Unlike `disableOnEdit` this also applies when creating. |
| `disabledWhen` | `object` | no | — | Disable while another field holds a value. Re-evaluated live, not only at render. `field` is another field's key in this form. Either `equals`, disabled while the field's value equals it, or `notIn`, disabled while the field's value is not in the list. With `hide`, the row is hidden while disabled, for a field that only exists for some values (an attribute's type-specific default). A disabled control is NOT submitted, which is usually the point: a bundle's Price must not post while Dynamic Price is on. |
| `falseValue` | `string` | no | — | Unchecked value. checkbox only: the value posted when unchecked. Defaults to "0". |
| `full_width` | `boolean` | no | — | Full-width row. Render the label above the control across the full row instead of in a side label column. Use for WYSIWYG and other tall editor fields. |
| `label` | `string` | no | — | Field label. Label shown next to the input. |
| `maskConfig` | `string` | no | — | Mask from store config. EAV forms only. A store config path holding a mask such as `{{name}} \| Shop`. On a new record the field fills itself from the named fields until the admin types into it. |
| `maskRefillsWhenCleared` | `boolean` | no | — | Mask refills when cleared. EAV forms only, with `maskConfig`: a cleared field refills at once instead of at the next change to its sources. |
| `note` | `string`\|`object` | no | — | Helper note. Muted text rendered below the input. On an EAV form it replaces the UI component notice and the attribute note; an empty string shows no note. An overlay may drop an inherited note with `{"$remove": true}`. |
| `options` | `array` of `object` | no | — | Inline options. Inline option list for select/multiselect as [{value, label}, ...]. |
| `optionsMethod` | `string` | no | — | Options source method. Method to invoke on the options source (defaults to toOptionArray). |
| `optionsSource` | `string` | no | — | Options source alias. For select/multiselect: alias registered in OptionSourceRegistry (e.g. magento.store.system). The pattern below rejects a class name, so a hand-written definition must register an alias in etc/di.xml. The runtime resolver does accept a class name, but only as the fallback for definitions the UI Bridge generates, where no alias exists to point at. Pattern: `^[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*)*$`. |
| `placeholder` | `string` | no | — | Placeholder. Placeholder text for text, textarea and multiselect search inputs. |
| `placement` | `object` | no | — | Storefront placement. EAV forms: a schematic of the storefront page with the slot this field fills marked, shown under the note on hover or focus. Usually supplied by the module that owns the attribute, through a definition resolver plugin. |
| `position` | `integer` | no | — | Position. Integer ordering within the fieldset. Min: 0. |
| `postFormat` | enum `"medium"`\|`"short"` | no | — | Posted date and time format. datetime only. Default `medium` suits convertLocalizedDateToUtc. `short` posts the numeric date with a four-digit year and a short time, for a controller that parses with Timezone::date() (an attribute's datetime default). |
| `readonly` | `boolean` | no | — | Read-only. Render the control non-editable while still submitting its value. Unlike `disabled`, a read-only field is still posted. |
| `readonlyOnEdit` | `boolean` | no | — | Read-only on edit. If true, the field is locked when editing an existing entity but still posts its value. The twin of `disableOnEdit` for an immutable identifier the save controller looks the record up by (e.g. an inventory source's code, which Source\Save reads from general[source_code]). |
| `renderer` | `string` | no | — | Snippet renderer. Render the field body via a snippet. Mutually exclusive with `type`. Pattern: `^snippet\.[a-z][a-z0-9_]*$`. |
| `required` | `boolean` | no | — | Required. Whether the value must be non-empty. |
| `rows` | `integer` | no | — | Textarea rows. For the textarea type: visible row count. Defaults to 5. Min: 1. |
| `rule_type` | `string` | no | — | Rule editor type. For a field rendered by snippet.rule_conditions: which condition tree to build, e.g. catalog or cart. Mirrors the same key on a fieldset. Pattern: `^[a-z][a-z0-9_]*$`. |
| `submitName` | `string` | no | — | Submit name override. POST key used when the wire format differs from the JSON field key (e.g. frontend_label[0]). Field key must match [a-z][a-z0-9_]* — use this for bracket-notation overrides. |
| `toggleLabel` | `string` | no | — | Inline control label. checkbox only: short text rendered beside the box, where the field label alone is not enough ("Enabled", "Merge on conflict"). |
| `trueValue` | `string` | no | — | Checked value. checkbox only: the value posted when checked. Defaults to "1". Stock save controllers do not all agree on what a checked box means — Synonyms\Save merges only on the string "true". |
| `type` | `string` | no | — | Field type. Built-in input type. Mutually exclusive with `renderer`. |
| `uploadUrl` | `string` | no | — | Upload route. For the image field type: the admin route the file is AJAX-uploaded to (e.g. theme/design_config_fileUploader/save). |
| `validation` | `object` | no | — | Validation rules. Map of rule name -> parameter, applied server-side by NebulaForm\Model\Validator and client-side by the Alpine field. Booleans enable flag rules (required, validate-code); numbers and strings parameterise rules such as minLength and maxLength. |
| `valuePath` | `string` | no | — | Provider binding. Bracketed path used to read nested entity data; submitName controls the corresponding POST name. |
| `visible` | `boolean` | no | — | Visible. Whether the field is rendered. |

### `fieldset`

**Fieldset**

| Property | Type | Required | Default | Description |
|---|---|---|---|---|
| `$remove` | const `true` | no | — | Remove flag. Overlay-only: removes this node from the merged definition (Merger honours `$remove` on any keyed object and on any list item with an id). |
| `all_field_name` | `string` | no | — | ACL tree "grant everything" field name. snippet.acl_resource_tree only: the posted field carrying the all-or-custom choice. Defaults to `all`, which is what the role form posts; an integration posts `all_resources`. |
| `column` | enum `"left"`\|`"right"`\|`"third"`\|`"full"` | no | — | Column slot. For columnar layouts: which column to render this fieldset into. |
| `columns` | `integer` | no | — | Internal column count. How many columns the fields inside this fieldset flow into. Min: 1. Max: 4. |
| `entity_noun` | `string` | no | — | SEO preview entity noun. snippet.seo_preview only: human noun used in the preview help text, e.g. product, category, page. |
| `entity_type` | `string` | no | — | SEO preview entity type. snippet.seo_preview only: entity key (product, category, cms_page) used to resolve the storefront URL suffix from scope config. Pattern: `^[a-z][a-z0-9_]*$`. |
| `fields` | `object` of `field` | no | — | Fields map. Map of field_name -> field definition. |
| `label` | `string` | no | — | Fieldset label. Header text shown above the fieldset. Empty string allowed for snippet-rendered fieldsets. |
| `meta_description_field` | `string` | no | — | SEO preview meta description field. snippet.seo_preview only: entity field read for the meta description. Defaults to `meta_description`. |
| `meta_title_field` | `string` | no | — | SEO preview meta title field. snippet.seo_preview only: entity field read for the meta title. Defaults to `meta_title`. |
| `open` | `boolean` | no | — | Initially open. Whether the collapsible fieldset starts expanded. |
| `position` | `integer` | no | — | Position. Integer ordering within the form. Min: 0. |
| `renderer` | `string` | no | — | Snippet renderer. Render the entire fieldset body via a snippet. Used when `fields` is absent or empty. Pattern: `^snippet\.[a-z][a-z0-9_]*$`. |
| `row` | `string` | no | — | Explicit row group. Two-column forms only (settings.layout = two-column): arbitrary key grouping fieldsets onto one horizontal row. Fieldsets sharing a value render side by side in declaration order. |
| `rule_type` | enum `"catalog"`\|`"cart"`\|`"sales"`\|`"sales_actions"` | no | — | Rule editor type. For rule-condition fieldsets rendered by snippet.rule_conditions: which rule engine to bind to. `sales_actions` renders the sales-rule "Apply To" tree (Product\Combine root, binds to actions_serialized, POSTs as rule[actions][...]). |
| `show_rating` | `boolean` | no | — | SEO preview rating. snippet.seo_preview only: whether the preview shows a sample star rating. Set false for an entity that never earns review stars in search results, such as a landing page. Defaults to true. |
| `subject_noun` | `string` | no | — | ACL tree subject noun. snippet.acl_resource_tree only: human noun for whatever the resources are being granted to, used in the tree's help text. Defaults to `role`. |
| `title_field` | `string` | no | — | SEO preview title field. snippet.seo_preview only: entity field read for the preview headline. Defaults to `name`. |
| `title_placeholder` | `string` | no | — | SEO preview title placeholder. snippet.seo_preview only: text shown in the headline while the title field is empty. |
| `url_extension` | `string` | no | — | SEO preview URL suffix override. snippet.seo_preview only: literal suffix (e.g. `.html`) overriding the one resolved from `entity_type`. |
| `url_field` | `string` | no | — | SEO preview URL field. snippet.seo_preview only: entity field read for the URL slug. Defaults to `url_key`. |
| `url_placeholder` | `string` | no | — | SEO preview URL placeholder. snippet.seo_preview only: text shown in the URL line while the slug field is empty. |
| `width` | `string` | no | — | Fieldset width. Fractional width of this fieldset inside its `row`, e.g. 1/2, 1/3, 3/4. Defaults to an equal split. Only 1/2, 1/3, 2/3, 1/4 and 3/4 map to a width class; anything else renders full width. Pattern: `^[1-9][0-9]*\/[1-9][0-9]*$`. |

### `fieldsets`

**Fieldsets map**

*(no named properties)*

### `formSettings`

**Form settings**

| Property | Type | Required | Default | Description |
|---|---|---|---|---|
| `backUrl` | `string` | no | — | Back URL. Admin route the Back button navigates to. |
| `backUrlParams` | `object` | no | — | Back URL params. Map of URL param name -> entity data key, appended to `backUrl`. For records whose Back is the parent they belong to rather than a listing (an order address goes back to its order, not to the order grid). |
| `buttons` | `array` of `object` | no | — | Extra toolbar buttons. Actions beside the shell's own Back / Delete / Save, for a page whose core counterpart carries a button the fixed action set cannot express. A button either navigates (`url`) or submits this form to another route (`submitsForm` + `action`) — an id travels as a route param in the first case and as a posted field in the second, never both. |
| `chrome` | `boolean` | no | — | Draw the form's own action bar. Default true. Set false for a form mounted inside a panel that already draws a title, Back, Reset and Save — otherwise the page carries two sets. Chrome only: the form still knows its own save and delete URLs, and the panel's buttons drive it. |
| `contextParams` | `array` of `string` | no | — | Context params. Request param names carried through save + prev/next as hidden inputs and nav-URL params (e.g. ret, productId, customerId). |
| `deleteNameField` | `string` | no | — | Field naming the record in the Delete confirmation. The Delete confirmation names the record by this field's value, and falls back to a generic question when the field is unset or empty. |
| `deleteParam` | `string` | no | — | Request param carrying the id to Delete. Defaults to the dataSource's `identifierParam`. Set it where the delete controller reads the id under a different name than the edit route uses: core's `deleteStore` wants `item_id` where the edit route declares `store_id`, and the button would otherwise navigate to a controller that finds nothing to delete. |
| `deleteUrl` | `string` | no | — | Delete URL. Admin route the Delete button navigates to. Whether the button appears for a *particular* record is the provider's call, not the definition's: return `_can_delete: false` in the entity data and the shell drops it (core's stock DeleteButton hides itself for the default stock and for one with a sales channel; a definition cannot express either). Chrome only — the controller behind the route is still what decides. |
| `fieldPrefix` | `string` | no | — | Field name prefix. Submit-time namespace for field names. Used by entities whose controllers expect `product[name]` instead of `name`. |
| `hiddenInputs` | `object` | no | — | Hidden POST inputs. Map of POST field name -> where its value comes from, rendered as hidden inputs. Read by HiddenInputResolver. Three source forms: `literal:foo` posts the raw string; `array:field` comma-splits into an array; anything else is the request param of that name, falling back to the entity-data key it names. Use it when a save controller needs a value the record does not carry as a field — newsletter queue creation posts `template_id`, which core reads from the request and which is otherwise lost between the GET and the POST. |
| `hiddenParams` | `array` of `string` | no | — | Hidden request params. Request params that are captured on page open and re-submitted as hidden inputs. |
| `identifierField` | `string` | no | — | Identifier field. Name of the DB-level identifier (e.g. entity_id, rule_id) used for load/save. |
| `identifierParam` | `string` | no | — | Identifier request param. DEPRECATED. The identifier param is now derived automatically from dataSource.config.identifierParam and must not be set manually in settings. This property is retained in the schema for backward compatibility with forms outside this repository. |
| `layout` | enum `"one-column"`\|`"two-column"`\|`"three-column"` | no | — | Columnar layout hint. Used by non-`layout`-tree forms to hint at a two- or three-column fieldset arrangement. |
| `pager` | `object` | no | — | Record pager. Opt-in prev/next navigation (Previous / Save & Previous / Save & Next / Next). `provider` is a RecordPagerRegistry alias; `editUrl` is the admin route the nav links target; `idParam` defaults to the dataSource identifierParam. |
| `readOnly` | `boolean` | no | — | View-only form. Drops Save, Save & Continue, Delete and the pager's save variants from the toolbar. For pages whose core counterpart is a detail screen with no save (a physical theme, a transaction, a billing agreement). Governs the chrome only — fields still need their own `readonly`. |
| `saveAndContinue` | `boolean` | no | — | Offer Save & Continue. Default true. Set false for a form that performs an action rather than editing a record: there is nothing to continue to, and running the action twice is a real mistake rather than a cosmetic one. |
| `saveLabel` | `string` | no | — | Primary submit button label. Defaults to "Save". For a form whose submit is not a save — an import, a run, an apply — so the button says what it does. |
| `saveUrl` | `string` | no | — | Save URL. Admin route the form POSTs to. |
| `sidebarRenderer` | `string` | no | — | Sidebar renderer. Snippet id rendered in the sidebar when the template supports one. Pattern: `^snippet\.[a-z][a-z0-9_]*$`. |
| `singleton` | `boolean` | no | — | A record that always exists and has no id. For a form whose subject is one row per something the request never names — the signed-in administrator's own account. Loading is gated on "is this new" rather than on "is there an id", because there is no id to find and an absent one would otherwise read as a create. |
| `template` | `string` | no | — | Template override. Override the phtml that renders the form shell, e.g. `Qoliber_NebulaCatalog::eav/form-with-sidebar.phtml`. |
| `title` | `string` | no | — | Page title. Displayed in the admin header above the form. |
| `titleField` | `string` | no | — | Title field. Entity field key whose value becomes the edit-page heading (with `title` dropping to the subtitle). Defaults to a common name/title/code lookup. |

### `layout`

**Layout tree**

Tree of nodes (row/column/section/tabs/fields/snippet).

*(no named properties)*

### `layoutNode`

**Layout node**

| Property | Type | Required | Default | Description |
|---|---|---|---|---|
| `$remove` | const `true` | no | — | Remove flag. Overlay-only: removes this node from the merged definition (Merger honours `$remove` on any keyed object and on any list item with an id). |
| `all_field_name` | `string` | no | — | ACL tree "grant everything" field name. snippet.acl_resource_tree only: the posted field carrying the all-or-custom choice. Defaults to `all`, which is what the role form posts; an integration posts `all_resources`. |
| `attribute` | `string` | no | — | Snippet attribute. EAV forms, snippet nodes: the attribute the snippet edits. The snippet renders only where that attribute's `apply_to` admits the product type, as a plain field does, so a section of such snippets and fields disappears for a type none of them applies to. Pattern: `^[a-z][a-z0-9_]*$`. |
| `children` | `array` of `layoutNode` | no | — | Child nodes |
| `condition` | `object` | no | — | Conditional rendering. Map of field -> expected value(s). The node is only rendered when the entity satisfies every condition. A value or list must match; `{"notIn": [...]}` must not. |
| `else` | *(union — see schema)* | no | — | — |
| `entity_noun` | `string` | no | — | SEO preview entity noun. snippet.seo_preview only: human noun used in the preview help text, e.g. product, category, page. |
| `entity_type` | `string` | no | — | SEO preview entity type. snippet.seo_preview only: entity key (product, category, cms_page) used to resolve the storefront URL suffix from scope config. Pattern: `^[a-z][a-z0-9_]*$`. |
| `fields` | `array` of `string` | no | — | Fields list. For type=section or type=fields: list of field names to render in order. |
| `groups` | `array` of `string` | no | — | Attribute groups. For EAV sections/tabs: list of attribute group codes to pull fields from. |
| `id` | `string` | no | — | Node id. Stable id used for overlay merging. Required on base rows, optional on leaf nodes. Pattern: `^[a-z][a-z0-9_]*$`. |
| `if` | `condition` | no | — | — |
| `label` | `string` | no | — | Node label. Displayed as section/tab header. |
| `meta_description_field` | `string` | no | — | SEO preview meta description field. snippet.seo_preview only: entity field read for the meta description. Defaults to `meta_description`. |
| `meta_title_field` | `string` | no | — | SEO preview meta title field. snippet.seo_preview only: entity field read for the meta title. Defaults to `meta_title`. |
| `placements` | `array` of `object` | no | — | Storefront placements. EAV forms, type=section: schematics drawn above the section's fields, one per storefront slot they fill. Each uses the rows of a field's `placement`, plus a title. Usually supplied by the module that owns the fields, through a definition resolver plugin. |
| `position` | `integer` | no | — | Position. Ordering among siblings. Min: 0. |
| `remainingGroups` | `boolean` | no | — | Absorb unmapped attribute groups. EAV forms only: render every attribute group not claimed by another node inside this one, instead of appending them globally below the form. At most one node per form should set it. |
| `renderer` | `string` | no | — | Snippet renderer. Render this node body via a snippet. Pattern: `^snippet\.[a-z][a-z0-9_]*$`. |
| `rule_type` | `string` | no | — | Rule editor type. snippet.rule_conditions only: which condition tree to build, e.g. catalog or cart. Mirrors the same key on a fieldset; a layout node needs it for the same reason. Pattern: `^[a-z][a-z0-9_]*$`. |
| `show_rating` | `boolean` | no | — | SEO preview rating. snippet.seo_preview only: whether the preview shows a sample star rating. Set false for an entity that never earns review stars in search results, such as a landing page. Defaults to true. |
| `slots` | `array` of `object` | no | — | Page overview slots. EAV forms, type=overview: the storefront page from top to bottom, one row per slot, drawn as a schematic with each row labelled. A field whose `placement` names a slot's `id` marks that row instead of showing its own schematic. Put the node at the layout root so it shows on every tab. Usually supplied by the module that owns the page, through a definition resolver plugin. |
| `subject_noun` | `string` | no | — | ACL tree subject noun. snippet.acl_resource_tree only: human noun for whatever the resources are being granted to, used in the tree's help text. Defaults to `role`. |
| `then` | *(union — see schema)* | no | — | — |
| `title_field` | `string` | no | — | SEO preview title field. snippet.seo_preview only: entity field read for the preview headline. Defaults to `name`. |
| `title_placeholder` | `string` | no | — | SEO preview title placeholder. snippet.seo_preview only: text shown in the headline while the title field is empty. |
| `type` | enum `"row"`\|`"column"`\|`"section"`\|`"tabs"`\|`"tab"`\|`"fields"`\|`"snippet"`\|`"overview"` | no | — | Node type. Node kind. Optional on overlay fragments that identify a base node by `id` only. |
| `url_extension` | `string` | no | — | SEO preview URL suffix override. snippet.seo_preview only: literal suffix (e.g. `.html`) overriding the one resolved from `entity_type`. |
| `url_field` | `string` | no | — | SEO preview URL field. snippet.seo_preview only: entity field read for the URL slug. Defaults to `url_key`. |
| `url_placeholder` | `string` | no | — | SEO preview URL placeholder. snippet.seo_preview only: text shown in the URL line while the slug field is empty. |
| `width` | `string` | no | — | Column width. For type=column: fractional width, e.g. 1/2, 1/3, 2/3. Pattern: `^[1-9][0-9]*\/[1-9][0-9]*$`. |
