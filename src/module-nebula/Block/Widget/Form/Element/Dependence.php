<?php

declare(strict_types=1);

namespace Nebula\Core\Block\Widget\Form\Element;

/**
 * Nebula dependence emitter — emits only a JSON payload that nebula-core
 * (ts/components/config-depends.ts) reads on DOMContentLoaded. The vanilla
 * RequireJS-wrapped boot script never runs in nebula because the admin
 * layout strips RequireJS.
 */
class Dependence extends \Magento\Backend\Block\Widget\Form\Element\Dependence
{
    private const PAYLOAD_ID = 'nebula-config-depends-data';

    public function __construct(
        \Magento\Backend\Block\Context $context,
        \Magento\Framework\Json\EncoderInterface $jsonEncoder,
        \Magento\Config\Model\Config\Structure\Element\Dependency\FieldFactory $fieldFactory,
        private readonly \Nebula\Core\Api\V1\AdminThemeStateInterface $themeState,
        array $data = [],
        ?\Magento\Framework\View\Helper\SecureHtmlRenderer $secureRenderer = null
    ) {
        parent::__construct($context, $jsonEncoder, $fieldFactory, $data, $secureRenderer);
    }

    protected function _toHtml()
    {
        // Under a legacy admin theme the RequireJS boot script this block replaces is present
        // again, and config-depends.ts is not loaded to read the payload.
        if (!$this->themeState->isNebulaRendering()) {
            return parent::_toHtml();
        }

        if (!$this->_depends) {
            // Marker so we can confirm from page source that the block ran but had no rules.
            return '<!-- nebula-depends: empty _depends -->';
        }

        $map = [];
        foreach ($this->_depends as $to => $sources) {
            $toId = $this->_fields[$to] ?? null;
            if ($toId === null) {
                continue;
            }
            foreach ($sources as $from => $field) {
                $fromId = $this->_fields[$from] ?? null;
                if ($fromId === null) {
                    continue;
                }
                /** @var \Magento\Config\Model\Config\Structure\Element\Dependency\Field $field */
                $map[$toId][] = [
                    'from' => $fromId,
                    'values' => array_map('strval', array_values($field->getValues())),
                    'negative' => (bool) $field->isNegative(),
                ];
            }
        }

        if (!$map) {
            return '';
        }

        $payload = $this->_jsonEncoder->encode($map);

        return /* @noEscape */ $this->secureRenderer->renderTag(
            'script',
            ['type' => 'application/json', 'id' => self::PAYLOAD_ID],
            $payload,
            false
        );
    }
}
