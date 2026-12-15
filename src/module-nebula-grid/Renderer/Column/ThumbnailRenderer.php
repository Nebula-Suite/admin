<?php

declare(strict_types=1);

namespace Nebula\Grid\Renderer\Column;

class ThumbnailRenderer extends AbstractColumnRenderer
{
    public function getComponentName(): string
    {
        return 'nebulaColumn_thumbnail';
    }

    public function getTemplate(): string
    {
        return 'Nebula_Grid::column/thumbnail.phtml';
    }
}
