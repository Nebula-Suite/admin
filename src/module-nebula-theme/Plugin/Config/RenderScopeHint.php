<?php

declare(strict_types=1);

namespace Nebula\Theme\Plugin\Config;

use Magento\Backend\Block\Template;
use Magento\Config\Block\System\Config\Form\Field as FieldBlock;
use Magento\Config\Model\Config\Structure;
use Magento\Config\Model\Config\Structure\Element\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\View\LayoutInterface;
use Nebula\Core\Block\Config\Form\Field as NebulaFieldBlock;
use Nebula\Theme\Model\ScopeHint\Resolver;
use Nebula\Theme\ViewModel\ScopeHintOverrides;

/**
 * Prints the scope hint next to each config field: the overrides popover and the inherit or override line.
 *
 * AvS_ScopeHint, when installed, has its own popover plugin on the same method; etc/adminhtml/di.xml
 * disables that one so a field never shows two hints.
 */
class RenderScopeHint
{
    private const TEMPLATE = 'Nebula_Theme::system/config/scope-hint.phtml';
    private const PANEL_PREFIX = 'scopehint-panel-';

    public function __construct(
        private readonly Resolver $resolver,
        private readonly ScopeHintOverrides $overrides,
        private readonly Structure $structure,
        private readonly LayoutInterface $layout
    ) {
    }

    /**
     * Render the hint and leave it on the element for the field renderer.
     *
     * @param FieldBlock $subject
     * @param AbstractElement $element
     * @return array{AbstractElement}
     */
    public function beforeRender(FieldBlock $subject, AbstractElement $element): array
    {
        $field = $this->field($element);
        $path = $field instanceof Field ? (string) ($field->getConfigPath() ?: $field->getPath()) : '';
        if ($path === '') {
            return [$element];
        }

        $groups = $this->overrides->group($this->resolver->below($path, $field));
        $source = $this->resolver->above($path, $field);
        if ($groups === [] && $source === null) {
            return [$element];
        }

        /** @var Template $block */
        $block = $this->layout->createBlock(Template::class);
        $html = $block->setTemplate(self::TEMPLATE)
            ->setData('view_model', $this->overrides)
            ->setData('groups', $groups)
            ->setData('source', $source)
            ->setData('panel_id', self::PANEL_PREFIX . preg_replace('/[^a-zA-Z0-9_-]/', '-', (string) $element->getHtmlId()))
            ->toHtml();
        if ($html === '') {
            return [$element];
        }

        $element->setData(NebulaFieldBlock::SCOPE_HINT, $html);

        return [$element];
    }

    /**
     * Nebula's field renderer prints the hint itself and takes it off the element. Any other renderer
     * (Magento's own outside the Nebula theme, field arrays) leaves it, so put it at the start of the
     * value cell instead.
     *
     * @param FieldBlock $subject
     * @param mixed $result
     * @param AbstractElement $element
     * @return mixed
     */
    public function afterRender(FieldBlock $subject, mixed $result, AbstractElement $element): mixed
    {
        $html = (string) $element->getData(NebulaFieldBlock::SCOPE_HINT);
        $element->unsetData(NebulaFieldBlock::SCOPE_HINT);
        if ($html === '' || !is_string($result)) {
            return $result;
        }

        return preg_replace_callback(
            '/<td class="value[^"]*">/',
            static fn (array $match): string => $match[0] . $html,
            $result,
            1
        ) ?? $result;
    }

    /**
     * The structure field behind a rendered element. Ask the structure rather than field_config:
     * Magento_Paypal maps relocated groups (payment_us/free/title) back to their stored path.
     */
    private function field(AbstractElement $element): ?Field
    {
        $config = (array) $element->getData('field_config');
        $structurePath = trim((string) ($config['path'] ?? '') . '/' . (string) ($config['id'] ?? ''), '/');
        $field = $this->structure->getElement($structurePath);
        if (!$field instanceof Field) {
            $field = $this->structure->getElementByConfigPath((string) ($config['config_path'] ?? $structurePath));
        }

        return $field instanceof Field ? $field : null;
    }
}
