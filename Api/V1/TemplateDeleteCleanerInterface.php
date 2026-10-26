<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Api\V1;

/**
 * A module that keeps its own rows keyed to an `email_template.template_id` registers
 * one of these, and {@see \Nebula\EmailTemplateEditor\Controller\Adminhtml\Template\Delete}
 * calls every registered cleaner inside the transaction that deletes the template.
 *
 * This exists because the free module must not know what the Pro block builder stores.
 * Before the 2026-08-24 split, Delete injected the builder's DocumentRepository directly —
 * free code depending on a Pro class. The failure it guards against is unchanged and is
 * why the call has to be transactional rather than an after-the-fact observer:
 * `nebula_email_document.template_id` is UNIQUE with no foreign key, so a stranded row
 * silently shadows whatever template later reoccupies that id, and the builder then opens
 * a DIFFERENT email's content. Both deletes commit together or neither does.
 *
 * Same pool shape as the rest of the estate: one adapter and one di.xml entry, never an
 * edit to a switch inside the controller.
 */
interface TemplateDeleteCleanerInterface
{
    /**
     * Remove everything this module keeps for the template.
     *
     * Called INSIDE the delete transaction, BEFORE the `email_template` row goes. Throwing
     * aborts the whole delete, which is the intended way to refuse.
     */
    public function cleanForTemplate(int $templateId): void;
}
