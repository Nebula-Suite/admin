<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\DataProvider;

use Magento\Newsletter\Model\TemplateFactory;
use Nebula\Component\Api\V1\DataProviderInterface;

/**
 * Loads a newsletter template into the NebulaForm fields. Field keys match the
 * stock save controller's expected params (code, subject, sender_name,
 * sender_email, text, styles), so the converted form posts back to the stock
 * newsletter/template/save unchanged.
 */
class NewsletterTemplateProvider implements DataProviderInterface
{
    public function __construct(
        private readonly TemplateFactory $templateFactory
    ) {
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function getData(array $config, array $params = []): array
    {
        $entityId = $params['entityId'] ?? null;

        if ($entityId === null) {
            return [];
        }

        $template = $this->templateFactory->create()->load((int) $entityId);

        if (!$template->getId()) {
            return [];
        }

        return [
            'template_id' => $template->getId(),
            'code' => $template->getTemplateCode(),
            'subject' => $template->getTemplateSubject(),
            'sender_name' => $template->getTemplateSenderName(),
            'sender_email' => $template->getTemplateSenderEmail(),
            'text' => $template->getTemplateText(),
            'styles' => $template->getTemplateStyles(),
        ];
    }
}
