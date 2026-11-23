<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Controller\Adminhtml\Preview;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Encryption\Helper\Security;
use Psr\Log\LoggerInterface;
use Nebula\EmailTemplateEditor\Controller\Adminhtml\JsonBodyCsrf;
use Nebula\EmailTemplateEditor\Model\Preview\PreviewVarsResolver;
use Nebula\EmailTemplateEditor\Model\Preview\Renderer;
use Throwable;

/**
 * POST nebulaemail/preview/render.
 *
 * Decodes the PreviewRequest JSON body (see ts/email/types.ts), resolves preview
 * variables (sample data, or a real business record when varsMode=record —
 * ACL-gated, via {@see PreviewVarsResolver}) and hands off to Renderer for the
 * actual template processing.
 */
class Render extends Action implements HttpPostActionInterface, CsrfAwareActionInterface
{
    use JsonBodyCsrf;

    public const ADMIN_RESOURCE = 'Magento_Email::template';

    public function __construct(
        Context $context,
        private readonly JsonFactory $jsonFactory,
        private readonly Renderer $renderer,
        private readonly PreviewVarsResolver $previewVarsResolver,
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
            $message = (string) __('Invalid form key. Reload the page and try again.');

            return $result->setHttpResponseCode(400)->setData([
                'html' => $this->errorHtml($message),
                'warnings' => [],
                'error' => $message,
            ]);
        }

        try {
            $varsMode = (string) ($body['varsMode'] ?? 'sample');
            // The block BUILDER (unlike the code editor) has no "Preview data"
            // selector to send the author to, so it asks the guidance message to
            // travel back as a `warnings` entry with NO html — see the branch below.
            $suppressGuidance = !empty($body['suppressGuidance']);

            // Live preview: real records may load (ACL-gated inside the resolver).
            // The SEND path (SendTest) calls the SAME resolver with allowRecord=false.
            [$vars, $entityType, , $fromRecord] = $this->previewVarsResolver->resolve($body, allowRecord: true);

            // "Real record" chosen but nothing loaded yet (no pick, unknown id, or no ACL):
            // the resolver fell back to sample arrays, and an entity template calling a
            // getter such as order.getCustomerName() on those would fail the render.
            if ($varsMode === 'record' && $entityType !== '' && !$fromRecord) {
                $recordId = trim((string) ($body['recordId'] ?? ''));
                $message = $recordId === ''
                    ? (string) __('Choose a record above to preview this template with real data.')
                    : (string) __('Record "%1" could not be loaded. Choose another record.', $recordId);

                return $result->setData([
                    'html' => $this->infoHtml($message),
                    'warnings' => [$message],
                    'error' => null,
                ]);
            }

            $renderRequest = $body;
            $renderRequest['vars'] = $vars;

            $rendered = $this->renderer->render($renderRequest);

            // An entity template rendered against SYNTHETIC sample data throws — it calls
            // real methods (getFormattedAddress(), payment blocks, {{layout}}) on the
            // order/customer object graph that synthetic arrays don't have. Rather than a
            // raw error, guide the author to the explicit, ACL-gated "Real record" mode.
            if ($rendered['error'] !== null && $entityType !== '' && $varsMode !== 'record') {
                $message = (string) __(
                    'This template previews against a real record. Choose "Real record" in the '
                    . '"Preview data" selector above to see it with actual data.'
                );

                if ($suppressGuidance) {
                    // The caller (the block builder) has no "Real record" selector for this
                    // message to point at, and explicitly asked not to receive a rendered
                    // card — empty html so it keeps its own locked-block placeholder instead
                    // of injecting the code editor's (here, misleading) guidance copy. This
                    // does NOT relax the security gate above: real records still load only
                    // via varsMode==='record' + a resolvable recordId + the entity's ACL.
                    return $result->setData([
                        'html' => '',
                        'warnings' => [$message],
                        'error' => null,
                    ]);
                }

                return $result->setData([
                    'html' => $this->infoHtml($message),
                    'warnings' => [$message],
                    'error' => null,
                ]);
            }

            return $result->setData($rendered);
        } catch (Throwable $e) {
            $this->logger->error(
                'Nebula EmailTemplateEditor Preview/Render failed: ' . $e->getMessage(),
                ['exception' => $e]
            );
            $message = (string) __('Could not render the preview. Check the admin error log.');

            return $result->setData([
                'html' => $this->errorHtml($message),
                'warnings' => [],
                'error' => $message,
            ]);
        }
    }

    /**
     * Redundant, timing-safe form_key check against the value carried inside
     * the JSON body.
     *
     * This is NOT the enforced CSRF gate. As an AbstractAction controller,
     * this class's CSRF protection is the framework's own: before execute()
     * ever runs, Magento\Backend\App\Request\BackendValidator calls
     * _processUrlKeys(), which validates the `form_key` REQUEST PARAM that the
     * admin client appends to the request URL/query (see JsonBodyCsrf for why
     * CsrfAwareActionInterface is not the active mechanism here). This method
     * is a second, belt-and-braces check against the form_key the client also
     * embeds in the JSON body, compared with a timing-safe comparison against
     * the current admin session's form key.
     */
    private function isFormKeyValid(array $body): bool
    {
        $formKey = $body['form_key'] ?? null;

        return is_string($formKey)
            && $formKey !== ''
            && Security::compareStrings($formKey, $this->formKey->getFormKey());
    }

    private function errorHtml(string $message): string
    {
        return '<div style="padding:16px;font-family:sans-serif;color:#b00">'
            . htmlspecialchars($message, ENT_QUOTES, 'UTF-8')
            . '</div>';
    }

    /** A neutral, non-alarming guidance card (not an error — the template is fine). */
    private function infoHtml(string $message): string
    {
        return '<div style="margin:16px;padding:20px 24px;font-family:sans-serif;color:#334155;'
            . 'background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;line-height:1.5">'
            . htmlspecialchars($message, ENT_QUOTES, 'UTF-8')
            . '</div>';
    }
}
