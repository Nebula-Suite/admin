---
title: "Bulk attribute updates"
description: "When Update Attributes saves at once and when it queues, the consumers a queued update needs, and how to change the cutoff."
template: concept
edition: free
related:
  - /admin/user/using-the-admin/bulk-attribute-editing/
  - /admin/developer/operations/cli/
  - /admin/developer/operations/known-limitations/
---

Update Attributes on the product grid saves a selection of up to 100 products at once and queues a larger one, as described for editors on [Bulk attribute editing](/admin/user/using-the-admin/bulk-attribute-editing/). This page covers the two things a developer controls: the message queue consumers a queued update needs, and the cutoff.

## The queued path

`Nebula\Theme\Model\Product\BulkAttributeSaver` saves a selection at or below its threshold through `Magento\Catalog\Model\Product\Action`, the same class core's queue consumers use, with the same reindexing. Above the threshold it publishes to Magento's stock `product_action_attribute.*` queues, exactly as core's own save controller does. The update is applied only when those consumers run. Until then the work waits in the `magento_operation` tables, and the editor sees no change.

The two consumers are listed by Magento's own command:

```bash
bin/magento queue:consumers:list | grep product_action_attribute
```

```
product_action_attribute.update
product_action_attribute.website.update
```

Magento's cron can start them through its `cron_consumers_runner` setting. Where it does not, start a consumer yourself. It keeps running and waits for messages:

```bash
bin/magento queue:consumers:start product_action_attribute.update
```

## Changing the cutoff

The threshold is the `syncThreshold` argument, 100 by default, set in `Nebula/Theme/etc/adminhtml/di.xml`. Override it from a module of your own:

```xml title="etc/adminhtml/di.xml"
<type name="Nebula\Theme\Model\Product\BulkAttributeSaver">
    <arguments>
        <argument name="syncThreshold" xsi:type="number">250</argument>
    </arguments>
</type>
```

A value below 1 is refused when the class is built.
