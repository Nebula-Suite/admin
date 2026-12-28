<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Controller\Adminhtml\Preview;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Email\Model\AbstractTemplate;
use Magento\Email\Model\TemplateFactory;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\TemplateTypesInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Encryption\Helper\Security;
use Psr\Log\LoggerInterface;
use Nebula\EmailTemplateEditor\Controller\Adminhtml\JsonBodyCsrf;
use Nebula\EmailTemplateEditor\Model\Preview\PreviewVarsResolver;
use Nebula\EmailTemplateEditor\Model\Preview\Renderer;
use Nebula\EmailTemplateEditor\Model\Preview\TestEmailSender;
use Throwable;

/**
 * POST nebulaemail/preview/sendtest.
 *
 * Renders the current builder draft (the SAME compiled text the live preview
 * renders, against the selected store view, with the author's Test-data
 * overrides) and emails it to an admin-typed address so it can be checked in a
 * real mail client. In dev, Mailpit catches it — no real mail leaves the box.
 *
 * HARD SAFETY RULE: a test send goes to an arbitrary admin-typed address, so it
 * resolves variables with SAMPLE data + the author's overrides ONLY — it MUST
 * NOT load a real business record, even if a recordId is present in the UI.
 * That is enforced by calling {@see PreviewVarsResolver::resolve()} with
 * allowRecord: false. (The live PREVIEW keeps its ACL-gated record mode; only
 * this send path is sample-only.)
 */
class SendTest extends Action implements HttpPostActionInterface, CsrfAwareActionInterface
{
    use JsonBodyCsrf;

    public const ADMIN_RESOURCE = 'Magento_Email::template';

    public function __construct(
        Context $context,
        private readonly JsonFactory $jsonFactory,
        private readonly PreviewVarsResolver $previewVarsResolver,
        private readonly Renderer $renderer,
        private readonly TestEmailSender $testEmailSender,
        private readonly TemplateFactory $templateFactory,
        private readonly FormKey $formKey,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute(): Json
    {
        $result = $this->jsonFactory->create();

        /** @var \Magento\Framework\App\Request\Http $request */
        $request = $this->getRequest();
        $body = json_decode((string) $request->getContent(), true);
        $body = is_array($body) ? $body : [];

        if (!$this->isFormKeyValid($body)) {
            return $result->setHttpResponseCode(400)->setData([
                'ok' => false,
                'error' => (string) __('Invalid form key. Reload the page and try again.'),
            ]);
        }

        $toEmail = trim((string) ($body['toEmail'] ?? ''));
        if ($toEmail === '') {
            return $result->setData(['ok' => false, 'error' => (string) __('Enter an email address.')]);
        }
        // A malformed address is a user error, not a server failure: return a clear,
        // specific message here rather than letting TestEmailSender's own (belt-and-
        // braces) validation throw into the generic "could not send" + error-log path
        // below. The sender still validates independently — this is not its only guard.
        if (filter_var($toEmail, FILTER_VALIDATE_EMAIL) === false) {
            return $result->setData(['ok' => false, 'error' => (string) __('Enter a valid email address.')]);
        }

        try {
            $storeId = (int) ($body['storeId'] ?? 0);

            // HARD SAFETY RULE: sample data + overrides ONLY — never a real record,
            // regardless of varsMode/recordId in the body.
            [$vars, $entityType] = $this->previewVarsResolver->resolve($body, allowRecord: false);

            $renderRequest = $body;
            $renderRequest['vars'] = $vars;
            $rendered = $this->renderer->render($renderRequest);

            if ($rendered['error'] !== null && $entityType !== '') {
                // Core templates call methods on real records, which sample values do not have.
                return $result->setData([
                    'ok' => false,
                    'error' => (string) __(
                        'The test email was not sent. Test emails always use sample data, and this template '
                        . 'needs a real record. Check it in the preview with a real record instead.'
                    ),
                ]);
            }

            if ($rendered['error'] !== null) {
                // A broken render must not be sent — surface the (already-safe,
                // generic) render error instead.
                return $result->setData(['ok' => false, 'error' => $rendered['error']]);
            }

            $subject = $this->processSubject($body, $vars, $storeId);

            $this->testEmailSender->send($toEmail, $subject, (string) $rendered['html'], $storeId);

            return $result->setData([
                'ok' => true,
                'message' => (string) __('Test email sent to %1 (sample data)', $toEmail),
            ]);
        } catch (Throwable $e) {
            $this->logger->error(
                'Nebula EmailTemplateEditor Preview/SendTest failed: ' . $e->getMessage(),
                ['exception' => $e]
            );

            return $result->setData([
                'ok' => false,
                'error' => (string) __('Could not send the test email. Check the admin error log.'),
            ]);
        }
    }

    /**
     * Filter the raw subject through the email template filter with the same
     * $vars, inside the store's frontend area (so `{{trans}}`/`{{var}}` in the
     * subject resolve exactly as they would for a real send). Empty subject
     * falls back to a neutral default; any filter failure degrades to the raw
     * subject rather than blocking the send.
     *
     * @param array<string, mixed> $body
     * @param array<string, mixed> $vars
     */
    private function processSubject(array $body, array $vars, int $storeId): string
    {
        $rawSubject = (string) ($body['subject'] ?? '');
        if (trim($rawSubject) === '') {
            return (string) __('Test email');
        }

        try {
            /** @var \Magento\Email\Model\Template $template */
            $template = $this->templateFactory->create();
            $template->setTemplateType(TemplateTypesInterface::TYPE_HTML);
            $template->setTemplateSubject($rawSubject);
            // getProcessedTemplateSubject() runs its own frontend-area emulation
            // via applyDesignConfig() from this design config. `store` must be set
            // (setDesignConfig() throws on a null store), so pass the store id
            // as-is — the same store the body/Renderer already used.
            $template->setDesignConfig([
                'area' => AbstractTemplate::DEFAULT_DESIGN_AREA,
                'store' => $storeId,
            ]);

            $processed = (string) $template->getProcessedTemplateSubject($vars);

            return $processed !== '' ? $processed : (string) __('Test email');
        } catch (Throwable $e) {
            $this->logger->warning(
                'Nebula EmailTemplateEditor Preview/SendTest could not process the subject: ' . $e->getMessage()
            );

            return $rawSubject;
        }
    }

    /**
     * Redundant, timing-safe form_key check against the value carried inside the
     * JSON body — mirrors Preview\Render::isFormKeyValid(). This is belt-and-
     * braces on top of the framework's own admin form-key param check (see the
     * JsonBodyCsrf trait docblock); a raw JSON body is otherwise not something
     * the param-based check inspects.
     */
    private function isFormKeyValid(array $body): bool
    {
        $formKey = $body['form_key'] ?? null;

        return is_string($formKey)
            && $formKey !== ''
            && Security::compareStrings($formKey, $this->formKey->getFormKey());
    }
}
