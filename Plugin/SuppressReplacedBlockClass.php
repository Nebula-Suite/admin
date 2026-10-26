<?php

declare(strict_types=1);

namespace Nebula\Form\Plugin;

use Magento\Framework\View\Element\Text;
use Magento\Framework\View\Layout;
use Magento\Framework\App\RequestInterface;
use Nebula\Component\Api\V1\DefinitionResolverInterface;
use Nebula\Form\Model\Form\RouteFormMap;

/**
 * Stop a legacy block a form definition names in `replacesClass` from ever
 * being built, on the routes that definition claims.
 *
 * The two existing suppressors both need something to aim at. `replaces` needs
 * a layout name, and {@see SuppressReplacedBlock} needs a name in layout at
 * render time. Several controllers give their block neither: they call
 * `$page->getLayout()->createBlock(Foo::class)` with no name after the layout
 * has been built, so the layout invents a name (`system\design\edit_0`) off an
 * increment counter. There is nothing stable to match, which is what the
 * SuppressReplacedBlock test records as the case it cannot help with.
 *
 * Blanking the HTML would not have been enough anyway. Design schedule fails
 * before it renders: `System\Design\Edit::_prepareLayout()` calls
 * `getToolbar()->addChild(...)`, and the toolbar lives inside the
 * `page.main.actions` container that {@see InjectFormLayout} removes on every
 * NebulaForm route (the form shell has its own action bar). So the block is
 * constructed into a layout that no longer has what it assumes, and the page
 * dies with "Call to a member function addChild() on false". Substituting the
 * class at creation is the only point early enough.
 *
 * Layout-declared blocks are unaffected: those go through
 * {@see \Magento\Framework\View\Element\BlockFactory} in the block generator,
 * never through `Layout::createBlock()`. This plugin therefore only ever sees
 * blocks some PHP asked for by hand, which is exactly the population it is for.
 */
class SuppressReplacedBlockClass
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly RouteFormMap $routeFormMap,
        private readonly DefinitionResolverInterface $definitionResolver
    ) {
    }

    /**
     * @param \Magento\Framework\View\Layout $subject
     * @param callable $proceed
     * @param string $type
     * @param string $name
     * @param array<string, mixed> $arguments
     * @return \Magento\Framework\View\Element\AbstractBlock
     */
    public function aroundCreateBlock(
        Layout $subject,
        callable $proceed,
        $type,
        $name = '',
        array $arguments = []
    ) {
        $match = $this->routeFormMap->find($this->request->getFullActionName());

        if ($match !== null && $this->isReplaced((string) $type, $match['replaces_class'])) {
            // An empty Text block: the caller still gets something it can hand
            // to addContent() / addLeft(), and it renders nothing.
            return $proceed(Text::class, $name, $this->withHeaderText($arguments, $match['form_id']));
        }

        return $proceed($type, $name, $arguments);
    }

    /**
     * Carry a header text onto the substitute.
     *
     * Some controllers title the page from the block they just built —
     * URL rewrite does `getTitle()->prepend($editBlock->getHeaderText())`.
     * A bare `Text` answers that with nothing, and the browser tab reads
     * "/ Magento Admin": a visible loss of function, caused by the fix for a
     * different one. The definition already says what the page is called, so
     * the substitute borrows `settings.title` and the controller gets a
     * sensible answer to a question it was always going to ask.
     *
     * Merged into any `data` the caller passed rather than replacing it, so a
     * controller that seeds the block with its record still gets it.
     *
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function withHeaderText(array $arguments, string $formId): array
    {
        try {
            $definition = $this->definitionResolver->resolve('form', $formId);
        } catch (\Throwable) {
            return $arguments;
        }

        $title = (string) ($definition['settings']['title'] ?? '');
        if ($title === '') {
            return $arguments;
        }

        $data = is_array($arguments['data'] ?? null) ? $arguments['data'] : [];
        $data['header_text'] = __($title);
        $arguments['data'] = $data;

        return $arguments;
    }

    /**
     * @param array<int, string> $replacedClasses
     */
    private function isReplaced(string $type, array $replacedClasses): bool
    {
        $type = ltrim($type, '\\');

        foreach ($replacedClasses as $class) {
            $class = ltrim($class, '\\');

            // is_a() with the string form so a subclass of the named block is
            // caught too, without autoloading anything that is not already
            // loaded by the time the controller asks for it.
            if ($type === $class || is_a($type, $class, true)) {
                return true;
            }
        }

        return false;
    }
}
