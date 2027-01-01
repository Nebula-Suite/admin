---
title: "Form examples: routes and actions"
description: "Examples 4 to 7: claiming a route, toolbar buttons, shaping the POST and screens without a save."
template: reference
edition: free
related:
  - /admin/developer/forms/examples/
  - /admin/developer/forms/saving-and-validation/
  - /admin/developer/forms/examples-eav-overlays/
---

Four worked form definitions about routes, toolbar buttons, the POST body and screens that are all action.

## Where to start

Pick the card for what you want to do.

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#4-claiming-a-route-that-is-not-an-identity">4. Claiming a route that is not an identity</a></h3>
<p class="card-body">Claim a route that is not an identity.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#5-extra-toolbar-buttons">5. Extra toolbar buttons</a></h3>
<p class="card-body">Add buttons to the toolbar.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#6-shaping-the-post-for-a-core-save-controller">6. Shaping the POST for a core save controller</a></h3>
<p class="card-body">Shape the POST for a core save controller.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#7-a-screen-with-no-save-and-a-screen-that-is-all-action">7. A screen with no save, and a screen that is all action</a></h3>
<p class="card-body">No save, or a screen that is all action.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

<section class="panel">

## 4. Claiming a route that is not an identity

A full action name usually identifies a page. On two core screens it does not, and
`routeWhen` is how a form says which of the requests on that action are its own. Core
forwards the website, store and store view editors to a single `editStore` action and
tells them apart by a value left in the registry. Core's URL rewrite screen picks one of
four edit blocks off request params, so the generic form claims the action only when none
of the specific ones apply. Several forms may declare the same route as long as each
guards it differently; the most specific match wins and an unguarded form is the fallback.

```json title="Nebula_Store/view/adminhtml/form/store_view_edit.json"
{
  "id": "store_view_edit",
  "acl": "Magento_Backend::store",
  "route": "adminhtml_system_store_editstore",
  "routeWhen": {
    "registry": {"store_type": "store"}
  },
  "replaces": "adminhtml_admin_save_confirm",
  "dataSource": {
    "provider": "store_view.form",
    "config": {"identifierParam": "store_id"}
  },
  "settings": {
    "title": "Store View",
    "identifierField": "store[store_id]",
    "backUrl": "adminhtml/system_store/index",
    "saveUrl": "adminhtml/system_store/save"
  },
  "hiddenFields": {
    "store_type": "store",
    "store_action": "edit"
  },
  "fieldsets": {
    "general": {
      "label": "General",
      "position": 10,
      "open": true,
      "fields": {
        "group_id": {
          "label": "Store",
          "type": "select",
          "submitName": "store[group_id]",
          "optionsSource": "nebula.store.group",
          "required": true,
          "position": 10
        },
        "name": {
          "label": "Name",
          "type": "text",
          "submitName": "store[name]",
          "required": true,
          "position": 20
        },
        "code": {
          "label": "Code",
          "type": "text",
          "submitName": "store[code]",
          "required": true,
          "position": 30
        },
        "is_active": {
          "label": "Status",
          "type": "toggle",
          "submitName": "store[is_active]",
          "position": 40
        }
      }
    }
  }
}
```

```json title="Nebula_Theme/view/adminhtml/form/url_rewrite_edit.json"
{
  "id": "url_rewrite_edit",
  "acl": "Magento_UrlRewrite::urlrewrite",
  "route": "adminhtml_url_rewrite_edit",
  "routeWhen": {
    "param": {"product": null, "category": null, "cms_page": null}
  },
  "replacesClass": "Magento\\UrlRewrite\\Block\\Edit",
  "dataSource": {
    "provider": "url_rewrite.form",
    "config": {"identifierParam": "id"}
  },
  "settings": {
    "title": "URL Rewrite",
    "identifierField": "url_rewrite_id",
    "backUrl": "adminhtml/url_rewrite/index",
    "saveUrl": "adminhtml/url_rewrite/save",
    "deleteUrl": "adminhtml/url_rewrite/delete"
  },
  "fieldsets": {
    "general": {
      "label": "General",
      "position": 10,
      "open": true,
      "fields": {
        "store_id": {
          "label": "Store",
          "type": "select",
          "required": true,
          "optionsSource": "magento.store.system",
          "optionsMethod": "getStoreValuesForForm",
          "position": 10
        },
        "request_path": {"label": "Request Path", "type": "text", "required": true, "position": 20},
        "target_path": {"label": "Target Path", "type": "text", "required": true, "position": 30},
        "redirect_type": {
          "label": "Redirect Type",
          "type": "select",
          "optionsSource": "magento.urlrewrite.option",
          "position": 40
        },
        "description": {"label": "Description", "type": "textarea", "rows": 3, "position": 50}
      }
    }
  }
}
```

**Keys worth noticing**

- A `routeWhen` value is one of three things: a scalar the key must equal, `null` for a key
  that must be **absent**, or `true` for a key that must be present with any value. Every
  entry must hold.
- `null` mirrors `Request::has()`, so a URL ending in `?product=` counts as present and the
  generic form stands aside.
- `replaces` removes a core block by its layout name. `replacesClass` suppresses one by
  class, for controllers that build their layout in PHP and leave the block with a
  generated name nothing can match.
- `hiddenFields` posts literal values. Core's store save controller branches on
  `store_type` and `store_action`, and neither is a field an administrator edits.
- A field **key** must match `[a-z][a-z0-9_]*`. Bracket notation belongs in `submitName`,
  which replaces the POST name outright.

**Source:** `Nebula_Store/view/adminhtml/form/store_view_edit.json`,
`Nebula_Theme/view/adminhtml/form/url_rewrite_edit.json`.

</section>

<section class="panel">

## 5. Extra toolbar buttons

The shell draws Back, Delete, Save and Save and Continue. `settings.buttons` adds the rest.
A button either navigates to a route, posts to one, or re-targets this form at another
route so the controller behind it receives the fields. Core's admin user screen needs all
three kinds: a POST that acts on an id alone, and a delete that verifies the current
password out of the form it was posted from.

```json title="Nebula_User/view/adminhtml/form/admin_user_edit.json"
{
  "id": "admin_user_edit",
  "acl": "Magento_User::acl_users",
  "route": "adminhtml_user_edit",
  "replaces": ["adminhtml.user.edit.tabs", "adminhtml.user.edit", "adminhtml.user.roles.grid.js"],
  "dataSource": {
    "provider": "admin_user.form",
    "config": {"identifierParam": "user_id"}
  },
  "settings": {
    "title": "Admin User",
    "identifierField": "user_id",
    "backUrl": "adminhtml/user/index",
    "saveUrl": "adminhtml/user/save",
    "buttons": [
      {
        "label": "Force Sign-In",
        "url": "adminhtml/user/invalidatetoken",
        "method": "post",
        "class": "ghost",
        "showWhen": "existing",
        "acl": "Magento_User::acl_users",
        "confirmTitle": "Revoke this user's tokens?",
        "confirm": "They will be signed out of the admin and any API session, and will need to sign in again."
      },
      {
        "label": "Delete User",
        "submitsForm": true,
        "action": "adminhtml/user/delete",
        "class": "danger",
        "showWhen": "existing",
        "confirmTitle": "Delete this user?",
        "confirm": "This cannot be undone. Your own current password must be filled in above for the deletion to be accepted."
      }
    ]
  },
  "fieldsets": {
    "user_info": {
      "label": "User Information",
      "position": 10,
      "open": true,
      "fields": {
        "username": {"label": "User Name", "type": "text", "required": true, "position": 10},
        "firstname": {"label": "First Name", "type": "text", "required": true, "position": 20},
        "lastname": {"label": "Last Name", "type": "text", "required": true, "position": 30},
        "email": {
          "label": "Email",
          "type": "email",
          "required": true,
          "position": 40,
          "validation": {"required": true, "email": true}
        },
        "is_active": {"label": "This Account is", "type": "toggle", "default": "1", "position": 50}
      }
    },
    "verification": {
      "label": "Current User Identity Verification",
      "position": 20,
      "open": true,
      "fields": {
        "current_password": {
          "label": "Your Password",
          "type": "password",
          "required": true,
          "position": 10,
          "note": "The delete and save controllers both read this out of the POST."
        }
      }
    }
  }
}
```

A submit that should not leave the page adds `target: "modal"`. The form posts into an
iframe inside a dialog, which is how a preview works without losing the edit behind it:

```json title="Nebula_Theme/view/adminhtml/form/newsletter_template_edit.json, settings only"
{
  "settings": {
    "buttons": [
      {
        "label": "Preview Template",
        "submitsForm": true,
        "action": "newsletter/template/drop",
        "target": "modal",
        "class": "ghost",
        "showWhen": "always"
      }
    ]
  }
}
```

**Keys worth noticing**

- `showWhen` defaults to `existing`. An action on a record has nothing to act on until the
  record is saved, so a button meant for a create page must say `always` or `new`.
- A navigating button carries the record id as a route param under `idParam`. A
  `submitsForm` button posts it as a field instead, never both.
- `target` is only read alongside `submitsForm`. On a plain link it does nothing.
- `class: "danger"` sets the tone and arms the destructive styling on the confirmation.
- `acl` on a button hides it from roles that could not use it. The controller behind the
  route is still what decides.
- `emits` makes a button client-side only. It posts nothing and navigates nowhere, it
  dispatches a DOM event on `window` that a panel elsewhere on the page listens for. A
  button that emits cannot also submit.
- For a screen that performs an action rather than editing a record, pair the buttons with
  `settings.saveAndContinue: false`, as in example 7.

**Source:** `Nebula_User/view/adminhtml/form/admin_user_edit.json`,
`Nebula_Theme/view/adminhtml/form/newsletter_template_edit.json`.

</section>

<section class="panel">

## 6. Shaping the POST for a core save controller

Nebula forms mostly post to controllers written for the core UI components, and those
controllers expect a particular request shape. Four settings between them cover it:
`fieldPrefix` namespaces every field, `identifierField` names the input carrying the record
id, `hiddenParams` copies request params onto the save URL, and `hiddenInputs` adds inputs
whose values come from somewhere other than a field.

```json title="Vendor_Module/view/adminhtml/form/vendor_source_edit.json"
{
  "id": "vendor_source_edit",
  "acl": "Vendor_Module::source",
  "route": ["vendor_module_source_new", "vendor_module_source_edit"],
  "dataSource": {
    "provider": "vendor_module_source.form",
    "config": {"identifierParam": "source_code"}
  },
  "settings": {
    "title": "Source",
    "titleField": "name",
    "identifierField": "general[id_field_name]",
    "fieldPrefix": "general",
    "backUrl": "vendor_module/source/index",
    "saveUrl": "vendor_module/source/save",
    "deleteUrl": "vendor_module/source/delete",
    "deleteParam": "source_code",
    "hiddenParams": ["store"],
    "hiddenInputs": {
      "template_id": "template_id",
      "back": "literal:edit",
      "channel_codes": "array:sales_channels"
    }
  },
  "fieldsets": {
    "general": {
      "label": "General",
      "position": 10,
      "open": true,
      "fields": {
        "source_code": {
          "label": "Code",
          "type": "text",
          "required": true,
          "readonlyOnEdit": true,
          "position": 10,
          "note": "Letters, digits and underscores. It cannot be changed once the source is saved."
        },
        "name": {"label": "Name", "type": "text", "required": true, "position": 20},
        "enabled": {
          "label": "Is Enabled",
          "type": "checkbox",
          "toggleLabel": "Enabled",
          "default": "1",
          "position": 30
        },
        "is_pickup_location_active": {
          "label": "Use as Pickup Location",
          "type": "checkbox",
          "toggleLabel": "Pickup location",
          "submitName": "general[extension_attributes][is_pickup_location_active]",
          "default": "0",
          "position": 40
        }
      }
    }
  }
}
```

That definition posts `general[source_code]`, `general[name]`, `general[enabled]`,
`general[extension_attributes][is_pickup_location_active]`, `general[id_field_name]`, the
form key, and the three hidden inputs.

**Keys worth noticing**

- `hiddenInputs` reads three source forms. `literal:edit` posts the raw string `edit`.
  `array:sales_channels` comma-splits a value into `channel_codes[]`. Anything else is the
  request param of that name, falling back to the record field it names.
- `hiddenParams` goes on the **save URL**, not into the body. The identifier param is added
  to that URL automatically when a record is being edited, because a core save controller
  that sees no id treats the POST as a create.
- `identifierField` is the body-level id. Native save controllers call
  `setData(getPostValue())`, so without it an edit silently becomes an insert.
- `deleteParam` covers a delete controller that reads the id under a different name than
  the edit route uses.
- `readonlyOnEdit` locks a field and still posts it. Use it, not `disableOnEdit`, whenever
  the save controller reads the value out of the body: a disabled control is not submitted.
- `submitName` replaces the POST name outright, `fieldPrefix` included, which is the only
  way to reach a nested key.

**Source:** `Nebula_Theme/view/adminhtml/form/inventory_source_form.json`,
`Nebula_Theme/view/adminhtml/form/newsletter_queue_edit.json`,
`Nebula_Theme/view/adminhtml/form/inventory_stock_form.json`.

</section>

<section class="panel">

## 7. A screen with no save, and a screen that is all action

Two forms that are not record editors. The first is a detail view of something the admin
cannot change: `settings.readOnly` drops Save, Save and Continue, Delete and the pager's
save variants, and each field says `readonly` for itself. The second performs an import.
It has no record and no id at all, which `singleton` tells the shell, and running it twice
is a real mistake rather than a cosmetic one, which is what `saveAndContinue: false` is
for.

```json title="Nebula_Store/view/adminhtml/form/design_theme_edit.json"
{
  "id": "design_theme_edit",
  "acl": "Magento_Theme::theme",
  "route": "adminhtml_system_design_theme_edit",
  "replaces": "theme_edit_tabs",
  "dataSource": {
    "provider": "design_theme.form",
    "config": {"identifierParam": "id"}
  },
  "settings": {
    "title": "Theme",
    "titleField": "theme_title",
    "identifierField": "theme_id",
    "readOnly": true,
    "backUrl": "adminhtml/system_design_theme/index"
  },
  "fieldsets": {
    "general": {
      "label": "Theme Settings",
      "position": 10,
      "open": true,
      "fields": {
        "theme_title": {"label": "Theme Title", "type": "text", "readonly": true, "position": 10},
        "parent_title": {"label": "Parent Theme", "type": "text", "readonly": true, "position": 20},
        "theme_path": {"label": "Theme Path", "type": "text", "readonly": true, "position": 30},
        "area": {"label": "Area", "type": "text", "readonly": true, "position": 40}
      }
    },
    "preview": {
      "label": "Theme Preview Image",
      "position": 20,
      "open": true,
      "renderer": "snippet.theme_preview"
    }
  }
}
```

```json title="Nebula_System/view/adminhtml/form/tax_rate_import_export.json"
{
  "id": "tax_rate_import_export",
  "acl": "Magento_TaxImportExport::import_export",
  "route": "tax_rate_importexport",
  "replacesClass": [
    "Magento\\TaxImportExport\\Block\\Adminhtml\\Rate\\ImportExport",
    "Magento\\TaxImportExport\\Block\\Adminhtml\\Rate\\ImportExportHeader"
  ],
  "settings": {
    "title": "Import and Export Tax Rates",
    "singleton": true,
    "saveUrl": "tax/rate/importPost",
    "saveLabel": "Import Tax Rates",
    "saveAndContinue": false,
    "backUrl": "tax/rate/index",
    "buttons": [
      {
        "label": "Export Tax Rates",
        "url": "tax/rate/exportPost",
        "method": "post",
        "class": "ghost",
        "showWhen": "always"
      }
    ]
  },
  "fieldsets": {
    "import": {
      "label": "Import Tax Rates",
      "position": 10,
      "open": true,
      "fields": {
        "import_rates_file": {
          "label": "CSV File",
          "type": "file",
          "required": true,
          "position": 10,
          "note": "Export first to see the exact column shape."
        }
      }
    }
  }
}
```

**Keys worth noticing**

- `readOnly` governs the chrome only. Without a `readonly` on each field the controls are
  still editable, and there is simply no button to save them with.
- A read-only form needs no `saveUrl` and no `deleteUrl`. Omitting `deleteUrl` is what
  removes the Delete button; a provider returning `_can_delete: false` removes it for one
  record.
- `singleton` says the record always exists and has no id. Without it the shell reads the
  missing id as a create and titles the page "New ...".
- `saveLabel` renames the primary submit for a page whose action has a name of its own.
- The action button uses `showWhen: "always"` because a singleton screen is never an
  existing record in the sense the default means.
- `replacesClass` takes a list. One screen often draws two core blocks, a body and a
  header, and both have to go.

**Source:** `Nebula_Store/view/adminhtml/form/design_theme_edit.json`,
`Nebula_System/view/adminhtml/form/tax_rate_import_export.json`.

</section>
