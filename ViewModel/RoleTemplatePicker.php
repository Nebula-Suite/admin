<?php

declare(strict_types=1);

namespace Nebula\Roles\ViewModel;

use Magento\Framework\View\Element\Block\ArgumentInterface;
use Nebula\Roles\Model\TemplateRegistry;

/**
 * Feeds the template picker on the role form.
 *
 * Everything the picker needs is resolved server-side against this
 * installation's ACL tree, so the browser never sees a resource id that does not
 * exist here — and it is told, per template, what could not be found. A picker
 * that silently offered "Sales Agent" while three of its resources were missing
 * would be the drift bug wearing a UI.
 */
class RoleTemplatePicker implements ArgumentInterface
{
    public function __construct(private readonly TemplateRegistry $registry)
    {
    }

    public function hasTemplates(): bool
    {
        return $this->registry->getAll() !== [];
    }

    /**
     * Templates as the picker's Alpine config.
     *
     * `grants` is the resolved id list, not the declaration: the picker proposes
     * exactly what will be ticked, and the preview it shows is therefore the
     * change that will actually happen.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getTemplates(): array
    {
        $out = [];

        foreach ($this->registry->getAll() as $template) {
            $out[] = [
                'id' => $template->getId(),
                'label' => (string) __($template->getLabel()),
                'description' => (string) __($template->getDescription()),
                'version' => $template->getVersion(),
                'grants' => $template->getGrants(),
                'grantCount' => count($template->getGrants()),
                'missing' => $template->getMissingResources(),
            ];
        }

        return $out;
    }

    /**
     * @return string JSON for x-data
     */
    public function getConfigJson(): string
    {
        return json_encode(
            ['templates' => $this->getTemplates()],
            JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR
        );
    }
}
