<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Controller\Adminhtml\Template;

use Magento\Backend\App\Action;
use Magento\Email\Model\ResourceModel\Template as TemplateResource;
use Magento\Email\Model\TemplateFactory;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Encryption\Helper\Security;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;
use Nebula\EmailTemplateEditor\Api\V1\TemplateDeleteCleanerInterface;
use Nebula\EmailTemplateEditor\Controller\Adminhtml\JsonBodyCsrf;
use Throwable;

/**
 * POST nebulaemail/template/delete — deletes a saved email template by id.
 *
 * A JSON POST like the other editor endpoints, so the form key travels in the
 * body and is validated explicitly (Magento's request-param CSRF check does not
 * see a raw JSON body). Header/footer partials are not deletable here — they are
 * reverted to the theme/file default via Partial/Reset instead.
 *
 * Anything another module keeps keyed to the template goes WITH it, in one
 * transaction, through the registered
 * {@see \Nebula\EmailTemplateEditor\Api\V1\TemplateDeleteCleanerInterface}
 * cleaners. On a free install there are none and this is a plain delete.
 *
 * The Pro block builder registers one, and the reason it must be transactional
 * rather than an observer is its own: `nebula_email_document.template_id` has no
 * foreign key, so deleting a template used to strand its JSON document forever —
 * and a stranded row is not merely litter, because `template_id` is unique and so
 * silently shadows whatever template later reoccupies that id, which would then
 * open in the builder showing a DIFFERENT email's content. Both deletes commit
 * together or neither does.
 */
class Delete extends Action implements HttpPostActionInterface, CsrfAwareActionInterface
{
    use JsonBodyCsrf;

    public const ADMIN_RESOURCE = 'Magento_Email::template';

    public function __construct(
        Action\Context $context,
        private readonly JsonFactory $resultJsonFactory,
        private readonly FormKey $formKey,
        private readonly TemplateFactory $templateFactory,
        private readonly TemplateResource $templateResource,
        private readonly ResourceConnection $resourceConnection,
        private readonly LoggerInterface $logger,
        /** @var TemplateDeleteCleanerInterface[] keyed by module, from di.xml. Empty on a free install. */
        private readonly array $cleaners = []
    ) {
        parent::__construct($context);
    }

    public function execute(): Json
    {
        $result = $this->resultJsonFactory->create();

        $data = json_decode((string) $this->getRequest()->getContent(), true);
        if (!is_array($data)) {
            $data = [];
        }

        if (!$this->isFormKeyValid($data)) {
            return $result->setHttpResponseCode(400)->setData([
                'success' => false,
                'message' => (string) __('Invalid form key. Reload the page and try again.'),
            ]);
        }

        $templateId = (int) ($data['templateId'] ?? $data['template_id'] ?? 0);
        if ($templateId <= 0) {
            return $result->setHttpResponseCode(400)->setData([
                'success' => false,
                'message' => (string) __('No email template was specified to delete.'),
            ]);
        }

        try {
            $template = $this->templateFactory->create();
            $template->load($templateId);

            if (!$template->getId()) {
                throw new LocalizedException(__('This email template no longer exists.'));
            }

            // Header/footer partials are config-selected overrides: deleting the row
            // would leave design/email/*_template pointing at a missing template. They
            // are reverted via Partial/Reset, never deleted here.
            $origCode = (string) $template->getOrigTemplateCode();
            if (in_array($origCode, ['design_email_header_template', 'design_email_footer_template'], true)) {
                throw new LocalizedException(__(
                    'The header and footer are managed here — reset them to the default instead of deleting.'
                ));
            }

            // Both rows or neither. A failure between them would either leave the
            // orphan document this cascade exists to prevent, or (worse) drop a
            // live template's document while the template itself survives —
            // reopening it in the builder would then auto-import from
            // `template_text` and quietly lose the block structure.
            $connection = $this->resourceConnection->getConnection();
            $connection->beginTransaction();
            try {
                foreach ($this->cleaners as $cleaner) {
                    $cleaner->cleanForTemplate($templateId);
                }
                $this->templateResource->delete($template);
                $connection->commit();
            } catch (Throwable $e) {
                $connection->rollBack();
                throw $e;
            }

            return $result->setData(['success' => true]);
        } catch (LocalizedException $e) {
            return $result->setHttpResponseCode(400)->setData([
                'success' => false,
                'message' => $e->getMessage(),
            ]);
        } catch (Throwable $e) {
            $this->logger->error(
                'Nebula EmailTemplateEditor/Template/Delete failed: ' . $e->getMessage(),
                ['exception' => $e]
            );

            return $result->setHttpResponseCode(500)->setData([
                'success' => false,
                'message' => (string) __('Could not delete the email template. Check the admin error log.'),
            ]);
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private function isFormKeyValid(array $data): bool
    {
        $submitted = $data['form_key'] ?? null;

        return is_string($submitted)
            && $submitted !== ''
            && Security::compareStrings($submitted, $this->formKey->getFormKey());
    }
}
