<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Model\Preview;

use Magento\Email\Model\TemplateFactory;
use Magento\Framework\AuthorizationInterface;
use Psr\Log\LoggerInterface;
use Nebula\EmailTemplateEditor\Model\EntityType\TemplateEntityTypes;
use Nebula\EmailTemplateEditor\Model\Vars\RecordVarsProvider;
use Nebula\EmailTemplateEditor\Model\Vars\SampleDataProvider;
use Throwable;

/**
 * Resolves the preview variables for an email preview/send request.
 *
 * Extracted verbatim from what used to live inline in
 * {@see \Nebula\EmailTemplateEditor\Controller\Adminhtml\Preview\Render::execute()}
 * so the same resolution is shared by the live PREVIEW (Render) and the SEND
 * path (SendTest) — the two must never drift.
 *
 * The one difference between the callers is expressed by `$allowRecord`:
 *  - Render passes `true`: a real business record loads ONLY in an explicit,
 *    authorized "Real record" preview (varsMode=record + a resolvable recordId
 *    + the entity's own ACL). This is the ACL gate that keeps
 *    `Magento_Email::template` alone from exposing customer/sales data.
 *  - SendTest passes `false`: a test email goes to an arbitrary admin-typed
 *    address, so it MUST NEVER load a real record regardless of varsMode /
 *    recordId — sample data + the author's test-data overrides only. That is
 *    the design-level safety rule for the send path.
 *
 * The override merge ({@see OverrideVarsMerger}) is applied in BOTH cases: it
 * runs AFTER resolution, layers only preview-only scalar values, and never
 * relaxes the record/ACL gate above.
 */
class PreviewVarsResolver
{
    public function __construct(
        private readonly TemplateFactory $templateFactory,
        private readonly SampleDataProvider $sampleDataProvider,
        private readonly RecordVarsProvider $recordVarsProvider,
        private readonly TemplateEntityTypes $entityTypes,
        private readonly OverrideVarsMerger $overrideVarsMerger,
        private readonly AuthorizationInterface $authorization,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @param array<string, mixed> $body        the decoded PreviewRequest body
     * @param bool                 $allowRecord  whether a real business record may load
     *     (Render: true; SendTest: false — sample only, the hard safety rule)
     * @return array{0: array<string, mixed>, 1: string, 2: array<string, mixed>, 3: bool}
     *     [$vars, $entityType, $templateArray, $fromRecord]; $fromRecord is true only
     *     when a real record loaded, false whenever the vars are synthesized samples
     */
    public function resolve(array $body, bool $allowRecord): array
    {
        $templateId = isset($body['templateId']) && $body['templateId'] !== null
            ? (int) $body['templateId']
            : null;
        $storeId = (int) ($body['storeId'] ?? 0);
        $varsMode = (string) ($body['varsMode'] ?? 'sample');
        $recordId = isset($body['recordId']) && $body['recordId'] !== null
            ? (string) $body['recordId']
            : null;

        [$templateArray, $entityType] = $this->loadTemplateContext($body, $templateId);

        $vars = [];
        if (
            $allowRecord
            && $varsMode === 'record'
            && $recordId !== null && $recordId !== ''
            && $entityType !== ''
            && $this->isEntityAllowed($entityType)
        ) {
            // Real business records load ONLY in an explicit, authorized "Real
            // record" preview. Sample mode never falls back to a production record
            // (that would silently disclose customer/order data to anyone who can
            // open the editor), and an admin without the entity's ACL is refused.
            // The SEND path never reaches this branch at all ($allowRecord=false).
            $vars = $this->recordVarsProvider->provide($entityType, $recordId, $storeId);
        }

        $fromRecord = $vars !== [];
        if (!$fromRecord) {
            // Sample mode, an unauthorized/unresolvable record, a non-entity
            // template, or ANY send request: synthesized data only.
            $vars = $this->sampleDataProvider->provide($templateArray);
        }

        // Author "test data": layer preview-only scalar overrides on top of the
        // already-resolved (and ACL-gated) $vars so a {{if}}/{{var}} can be
        // exercised. This runs AFTER resolution, so it never relaxes the
        // record/ACL gate above.
        $vars = $this->overrideVarsMerger->merge($vars, $body['overrideVars'] ?? []);

        return [$vars, $entityType, $templateArray, $fromRecord];
    }

    /**
     * Whether the current admin may load this entity type's REAL data. The base
     * `Magento_Email::template` permission is not enough to read customer/sales
     * records — the entity's own ACL is required.
     */
    private function isEntityAllowed(string $entityType): bool
    {
        $acl = $this->entityTypes->aclResource($entityType);

        return $acl === null || $this->authorization->isAllowed($acl);
    }

    /**
     * Build the `template` array SampleDataProvider expects and resolve the
     * entity type RecordVarsProvider needs, from the persisted template (when
     * templateId points at a saved one) plus whatever the request body itself
     * already carries.
     *
     * @param array<string, mixed> $body
     * @return array{0: array<string, mixed>, 1: string}
     */
    private function loadTemplateContext(array $body, ?int $templateId): array
    {
        $entityType = isset($body['entityType']) ? (string) $body['entityType'] : '';
        $origTemplateVariables = null;
        $origTemplateCode = null;

        if ($templateId !== null && $templateId > 0) {
            try {
                $template = $this->templateFactory->create();
                $template->load($templateId);
                if ($template->getId()) {
                    $origTemplateVariables = $template->getOrigTemplateVariables();
                    $origTemplateCode = $template->getOrigTemplateCode();
                }
            } catch (Throwable $e) {
                // A template that no longer exists (or fails to load) shouldn't break
                // the preview: sample data still renders without entity-specific values.
                $this->logger->warning(
                    'Nebula EmailTemplateEditor PreviewVarsResolver could not load template '
                        . $templateId . ': ' . $e->getMessage()
                );
            }
        }

        if ($entityType === '') {
            $entityType = $this->entityTypes->resolve($origTemplateCode);
        }

        $templateArray = [
            'templateId' => $templateId,
            'type' => $body['type'] ?? 'html',
            'text' => $body['text'] ?? '',
            'styles' => $body['styles'] ?? '',
            'origTemplateCode' => $origTemplateCode,
            'origTemplateVariables' => $origTemplateVariables,
            'entityType' => $entityType !== '' ? $entityType : null,
        ];

        return [$templateArray, $entityType];
    }
}
