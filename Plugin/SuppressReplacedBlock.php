<?php

declare(strict_types=1);

namespace Nebula\Form\Plugin;

use Magento\Backend\Block\Widget;
use Magento\Framework\App\RequestInterface;
use Nebula\Form\Model\Form\RouteFormMap;

/**
 * Suppress a legacy block that a form definition names in `replaces`, when
 * removing it from the layout was never going to work.
 *
 * `replaces` is normally honoured by InjectFormLayout, which turns it into a
 * layout removal. That only works for blocks the layout knows about. Several
 * controllers call `loadLayout()` first and then `_addContent(createBlock(...))`,
 * so by the time the block exists the layout updates have already been applied
 * and there is nothing left to remove. Email Templates is the clearest case: its
 * block is named `template_edit`, the definition asks for it to be replaced, and
 * both forms rendered anyway.
 *
 * This is deliberately narrower than {@see SuppressLegacyForm}, which blanks any
 * legacy form container on a matched route. That works because a container is by
 * definition the old form. `Widget` is a much broader base, so this suppresses
 * only blocks the definition named, which keeps it to what someone explicitly
 * asked for rather than guessing.
 *
 * Blocks the controller creates with no name at all are handled one step
 * earlier, by {@see SuppressReplacedBlockClass} and the `replacesClass` key.
 * Blanking their HTML is not enough: the block is already constructed by then,
 * and a legacy container's `_prepareLayout()` reaches for the toolbar that the
 * injected layout update has just removed.
 */
class SuppressReplacedBlock
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly RouteFormMap $routeFormMap
    ) {
    }

    /**
     * @param \Magento\Backend\Block\Widget $subject
     * @param callable $proceed
     * @return string
     */
    public function aroundToHtml(Widget $subject, callable $proceed): string
    {
        $match = $this->routeFormMap->find($this->request->getFullActionName());
        if ($match === null) {
            return (string) $proceed();
        }

        $name = $subject->getNameInLayout();
        if ($name !== '' && in_array($name, $match['replaces'], true)) {
            return '';
        }

        return (string) $proceed();
    }
}
