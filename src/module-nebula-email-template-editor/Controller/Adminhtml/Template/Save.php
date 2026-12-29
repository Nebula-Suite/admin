<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Controller\Adminhtml\Template;

use Magento\Backend\App\Action;
use Magento\Config\Model\ResourceModel\Config\Data\CollectionFactory as ConfigDataCollectionFactory;
use Magento\Email\Model\ResourceModel\Template as TemplateResource;
use Magento\Email\Model\Template;
use Magento\Email\Model\TemplateFactory;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\TemplateTypesInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Encryption\Helper\Security;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;
use Nebula\EmailTemplateEditor\Controller\Adminhtml\JsonBodyCsrf;
use Nebula\EmailTemplateEditor\Model\Partial\PartialManager;
use Throwable;

/**
 * Persists the template being edited, or (for `mode` header/footer) delegates
 * to {@see PartialManager} — the header/footer partials live behind a
 * config-selected override rather than a plain grid row, so their save path
 * is different even though the editor UI treats them the same as a template.
 */
class Save extends Action implements HttpPostActionInterface, CsrfAwareActionInterface
{
    use JsonBodyCsrf;

    public const ADMIN_RESOURCE = 'Magento_Email::template';

    private const MAX_VARIABLES_BYTES = 65535;

    private const MODE_HEADER = 'header';
    private const MODE_FOOTER = 'footer';

    /**
     * `orig_template_code` values marking a row as a config-selected
     * header/footer partial — the values Template/Delete refuses to delete
     * and PartialManager stamps on the rows it manages.
     */
    private const MANAGED_PARTIAL_ORIG_CODES = [
        'design_email_header_template',
        'design_email_footer_template',
    ];

    public function __construct(
        Action\Context $context,
        private readonly JsonFactory $resultJsonFactory,
        private readonly FormKey $formKey,
        private readonly TemplateFactory $templateFactory,
        private readonly TemplateResource $templateResource,
        private readonly PartialManager $partialManager,
        private readonly ConfigDataCollectionFactory $configDataCollectionFactory,
        private readonly LoggerInterface $logger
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

        // The request body carries `form_key` itself (this is a JSON POST, not
        // a form submit), so it is not covered by Magento's request-param-based
        // CSRF check. Validate it explicitly rather than relying on the
        // `X-Requested-With` bypass that check gives XHR requests.
        if (!$this->isFormKeyValid($data)) {
            return $result->setHttpResponseCode(400)->setData([
                'success' => false,
                'message' => (string) __('Invalid form key. Reload the page and try again.'),
            ]);
        }

        $mode = (string) ($data['mode'] ?? 'template');

        try {
            if ($mode === self::MODE_HEADER || $mode === self::MODE_FOOTER) {
                return $result->setData($this->savePartial($mode, $data));
            }

            return $result->setData($this->saveTemplate($data));
        } catch (LocalizedException $e) {
            return $result->setHttpResponseCode(400)->setData([
                'success' => false,
                'message' => $e->getMessage(),
            ]);
        } catch (Throwable $e) {
            $this->logger->error(
                'Nebula EmailTemplateEditor/Template/Save failed: ' . $e->getMessage(),
                ['exception' => $e]
            );

            return $result->setHttpResponseCode(500)->setData([
                'success' => false,
                'message' => (string) __('Could not save the email template. Check the admin error log.'),
            ]);
        }
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function savePartial(string $which, array $data): array
    {
        // Saving a header/footer writes design/email/*_template configuration, so it
        // needs the System Configuration permission — not just email-template access.
        if (!$this->_authorization->isAllowed('Magento_Config::config')) {
            throw new LocalizedException(
                __('You do not have permission to change the header and footer configuration.')
            );
        }

        $storeId = (int) ($data['storeId'] ?? $data['store_id'] ?? 0);
        $text = (string) ($data['text'] ?? $data['template_text'] ?? '');
        $styles = (string) ($data['styles'] ?? $data['template_styles'] ?? '');

        $templateId = $this->partialManager->save($which, $storeId, $text, $styles);

        return ['success' => true, 'templateId' => $templateId];
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function saveTemplate(array $data): array
    {
        $templateId = (int) ($data['templateId'] ?? $data['template_id'] ?? 0);

        /** @var Template $template */
        $template = $this->templateFactory->create();
        if ($templateId > 0) {
            $template->load($templateId);
            if (!$template->getId()) {
                throw new LocalizedException(__('This email template no longer exists.'));
            }

            $this->assertPartialRowEditAllowed($template, $data);
        } else {
            $this->assertNewRowOrigCodeAllowed($data);
        }

        $this->applyWhitelistedFields($template, $data, !$template->getId());

        if ((string) $template->getTemplateCode() === '') {
            throw new LocalizedException(__('The template name is required.'));
        }

        $this->templateResource->save($template);

        return ['success' => true, 'templateId' => (int) $template->getId()];
    }

    /**
     * Copies only the known-safe, persistable template fields from the
     * decoded request body onto the entity — never the raw payload — so a
     * tampered request cannot mass-assign arbitrary columns via setData().
     *
     * Accepts both the camelCase keys the editor's JS actually sends
     * (subject/text/styles/code) and the underlying Magento entity field
     * names (template_subject/template_text/...), so either caller shape
     * whitelists cleanly onto the same persisted fields: template_code,
     * template_subject, template_text, template_styles, template_type,
     * orig_template_code and, for a new row only, orig_template_variables.
     *
     * @param array<string, mixed> $data
     */
    private function applyWhitelistedFields(Template $template, array $data, bool $isNew): void
    {
        $subject = $data['subject'] ?? $data['template_subject'] ?? null;
        if ($subject !== null) {
            $template->setTemplateSubject((string) $subject);
        } elseif ($isNew) {
            $template->setTemplateSubject('');
        }

        $code = $data['code'] ?? $data['template_code'] ?? null;
        if ($code !== null && (string) $code !== '') {
            $template->setTemplateCode((string) $code);
        }

        $text = $data['text'] ?? $data['template_text'] ?? null;
        if ($text !== null) {
            $template->setTemplateText((string) $text);
        } elseif ($isNew) {
            $template->setTemplateText('');
        }

        $styles = $data['styles'] ?? $data['template_styles'] ?? null;
        if ($styles !== null) {
            $template->setTemplateStyles((string) $styles);
        }

        $type = $data['type'] ?? $data['template_type'] ?? null;
        if ($type !== null) {
            $template->setTemplateType($this->resolveTemplateType($type));
        } elseif ($isNew) {
            $template->setTemplateType(TemplateTypesInterface::TYPE_HTML);
        }

        $origCode = $data['origTemplateCode'] ?? $data['orig_template_code'] ?? null;
        if ($origCode !== null) {
            $template->setOrigTemplateCode((string) $origCode);
        }

        $variables = $data['origTemplateVariables'] ?? null;
        if ($isNew && $this->isVariableList($variables)) {
            $template->setOrigTemplateVariables($variables);
        }
    }

    /**
     * Core unserializes this column when it opens a template, so only a JSON object of labels is stored.
     */
    private function isVariableList(mixed $value): bool
    {
        if (!is_string($value) || !str_starts_with(ltrim($value), '{') || strlen($value) > self::MAX_VARIABLES_BYTES) {
            return false;
        }

        $variables = json_decode($value, true);

        return is_array($variables) && array_filter($variables, 'is_string') === $variables;
    }

    /**
     * Template mode must not be a side door around the module's own
     * header/footer gates when the targeted EXISTING row is (or is wired as)
     * live email chrome:
     *
     *  - `orig_template_code` may never be rewritten INTO or OUT OF the managed
     *    `design_email_(header|footer)_template` values on an existing row —
     *    clearing it on a managed partial row would defeat Template/Delete's
     *    managed-partial refusal, allowing a delete that leaves
     *    `design/email/*_template` pointing at a missing row (every email for
     *    that scope then renders with an empty header/footer);
     *  - editing a managed partial row, or any row some scope's
     *    `design/email/*_template` configuration currently points at, changes
     *    the live chrome wrapping every transactional email — so it requires
     *    Magento_Config::config, exact parity with savePartial().
     *
     * Everything else stays stock-parity: a normal template row saves with
     * Magento_Email::template alone — as does a brand-new one, unless it is
     * being created WITH a managed code (see assertNewRowOrigCodeAllowed()).
     *
     * @param array<string, mixed> $data
     * @throws LocalizedException
     */
    private function assertPartialRowEditAllowed(Template $template, array $data): void
    {
        $currentOrig = (string) $template->getOrigTemplateCode();
        $currentManaged = in_array($currentOrig, self::MANAGED_PARTIAL_ORIG_CODES, true);

        $incoming = $data['origTemplateCode'] ?? $data['orig_template_code'] ?? null;
        if ($incoming !== null && (string) $incoming !== $currentOrig) {
            $incomingManaged = in_array((string) $incoming, self::MANAGED_PARTIAL_ORIG_CODES, true);
            if ($currentManaged || $incomingManaged) {
                throw new LocalizedException(
                    __('The header/footer origin of an existing template cannot be changed.')
                );
            }
        }

        if (
            ($currentManaged || $this->isAssignedAsEmailChrome((int) $template->getId()))
            && !$this->_authorization->isAllowed('Magento_Config::config')
        ) {
            throw new LocalizedException(
                __('You do not have permission to change the header and footer configuration.')
            );
        }
    }

    /**
     * The same managed-code fence, for a row that does not exist yet.
     *
     * {@see assertPartialRowEditAllowed()} guards EXISTING rows, but creation
     * accepts `origTemplateCode` too — so without this an admin holding only
     * Magento_Email::template could mint a brand-new row stamped
     * `design_email_(header|footer)_template`. That row is inert (no
     * `design/email/*_template` points at it), yet it reads as managed chrome
     * everywhere afterwards: this module's Template/Delete refuses to delete
     * it, and the existing-row fence then refuses to clear the stamp — a
     * self-made row nobody without the config permission can ever remove.
     * Creating one therefore needs Magento_Config::config, exactly like editing
     * one, and fails with the same message + JSON shape.
     *
     * Creation with any other `orig_template_code` (or none) is untouched —
     * stock parity.
     *
     * @param array<string, mixed> $data
     * @throws LocalizedException
     */
    private function assertNewRowOrigCodeAllowed(array $data): void
    {
        $incoming = $data['origTemplateCode'] ?? $data['orig_template_code'] ?? null;
        if ($incoming === null || !in_array((string) $incoming, self::MANAGED_PARTIAL_ORIG_CODES, true)) {
            return;
        }

        if (!$this->_authorization->isAllowed('Magento_Config::config')) {
            throw new LocalizedException(
                __('You do not have permission to change the header and footer configuration.')
            );
        }
    }

    /**
     * Whether any scope's `design/email/header_template` / `footer_template`
     * row currently points at this template id — editing such a row rewrites
     * live email chrome no matter what the row itself is named.
     */
    private function isAssignedAsEmailChrome(int $templateId): bool
    {
        if ($templateId <= 0) {
            return false;
        }

        $collection = $this->configDataCollectionFactory->create();
        $collection->addFieldToFilter(
            'path',
            ['in' => ['design/email/header_template', 'design/email/footer_template']]
        );
        $collection->addFieldToFilter('value', (string) $templateId);
        $collection->setPageSize(1);

        return $collection->getSize() > 0;
    }

    private function resolveTemplateType(mixed $type): int
    {
        if (is_numeric($type)) {
            return (int) $type;
        }

        return $type === 'text' ? TemplateTypesInterface::TYPE_TEXT : TemplateTypesInterface::TYPE_HTML;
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
