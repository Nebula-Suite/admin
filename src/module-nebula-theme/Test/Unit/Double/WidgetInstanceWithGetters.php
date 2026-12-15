<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Double;

use Magento\Widget\Model\Widget\Instance;

/**
 * A widget `Instance` that admits the five getters `WidgetInstanceData` calls.
 *
 * All five are answered by `DataObject::__call()` off the row's column names;
 * none is declared, and only `getPageGroups` even appears as an `@method` tag.
 * PHPUnit 12 removed `MockBuilder::addMethods()`, which is what the test used to
 * conjure them, so they are declared here against the types the view model
 * actually treats them as.
 *
 * The return types are deliberately loose where the database is: `sort_order`
 * and `theme_id` come back as strings from the row and as ints once saved
 * through the model, and the view model casts both. Pinning them tighter here
 * would make the double stricter than the thing it doubles, and the test would
 * pass against a contract production never has.
 *
 * Abstract so nothing instantiates it; `createMock()` generates the concrete
 * double. {@see \Nebula\Component\Test\Unit\Double\AdminAuthSession} for
 * the same pattern on the admin session.
 */
abstract class WidgetInstanceWithGetters extends Instance
{
    abstract public function getInstanceType(): ?string;

    abstract public function getTitle(): ?string;

    /** @return int|string|null */
    abstract public function getSortOrder();

    /** @return int|string|null */
    abstract public function getThemeId();

    /** @return array<int, array<string, mixed>>|null */
    abstract public function getPageGroups();
}
