<?php

declare(strict_types=1);

namespace Nebula\Media\Api\V1;

/**
 * A capability contributed into the media surface.
 *
 * Free owns the media page, the browser component, the endpoints and the picker. Anything that
 * adds to it, whether from Nebula Pro or a third party, arrives through here: it registers into
 * {@see \Nebula\Media\Model\MediaCapabilityPool} from its own `di.xml`, and its
 * `getConfig()` is merged into the single `x-data` JSON the page already builds. The component
 * reads `config.capabilities.focal?.saveUrl` and renders nothing when the key is absent.
 *
 * That replaces the arrangement this seam was built to end, where Nebula Pro's own page block
 * hardcoded eight free endpoint URLs alongside four of its own, so any change to a free route
 * silently broke a block in another repository.
 *
 * There is no `isInstalled()` and no licence check anywhere in the free package. A capability is
 * present because a module registered it, and absent because no module did. Uninstalling the
 * contributor removes the DI entry and the page degrades on its own.
 *
 * @api
 */
interface MediaCapabilityInterface
{
    /**
     * Stable machine code, e.g. `insert`, `focal`, `editor`, `history`.
     *
     * This is the key the front end reads, so treat it as published: renaming it is a breaking
     * change for anything that checks for the capability.
     */
    public function getCode(): string;

    /**
     * Is this capability usable by the current admin user, right now?
     *
     * ACL and config aware, and it must check the resource guarding **this capability's own
     * endpoints** rather than the page's. A role that can open the media page but cannot call
     * `nebulaimage/focal/save` should not be shown a focal panel that 403s when used.
     */
    public function isAvailable(): bool;

    /**
     * Endpoints and options for the front end.
     *
     * The pool validates the shape and refuses a malformed contribution rather than merging it,
     * because this ends up inside the page's `x-data` attribute: scalar or array leaves only,
     * no objects, no closures.
     *
     * @return array<string, mixed>
     */
    public function getConfig(): array;
}
