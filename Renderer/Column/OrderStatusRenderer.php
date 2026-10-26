<?php

declare(strict_types=1);

namespace Nebula\Theme\Renderer\Column;

use Magento\Framework\Escaper;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\LayoutInterface;
use Nebula\Component\Model\PhtmlRenderer;
use Nebula\Grid\Renderer\Column\AbstractColumnRenderer;
use Nebula\Grid\Renderer\Column\BadgeRenderer;
use Nebula\Theme\ViewModel\OrderStatusBadge;

class OrderStatusRenderer extends AbstractColumnRenderer
{
    public function __construct(
        Escaper $escaper,
        UrlInterface $urlBuilder,
        LayoutInterface $layout,
        PhtmlRenderer $phtmlRenderer,
        private readonly OrderStatusBadge $orderStatusBadge
    ) {
        parent::__construct($escaper, $urlBuilder, $layout, $phtmlRenderer);
    }

    public function getComponentName(): string
    {
        return 'nebulaColumn_orderStatus';
    }

    public function getTemplate(): string
    {
        return 'Nebula_Theme::snippet/order_status_badge.phtml';
    }

    protected function toViewData(array $column, string $key, array $item): array
    {
        $status = (string) ($item[$key] ?? '');
        $label = (string) ($column['filterOptions'][$status] ?? $status);
        if ($column['filterOptionsTranslate'] ?? true) {
            $label = (string) __($label);
        }
        $tone = $this->orderStatusBadge->getTone($status, isset($item['state']) ? (string) $item['state'] : null);

        return [
            'label' => $label,
            'badge_class' => BadgeRenderer::BADGE_CLASS_MAP[$tone],
        ];
    }
}
