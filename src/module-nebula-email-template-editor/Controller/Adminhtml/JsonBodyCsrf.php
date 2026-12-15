<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Controller\Adminhtml;

use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;

/**
 * CsrfAwareActionInterface implementation for the editor's JSON POST
 * controllers — currently a no-op, kept only for interface correctness.
 *
 * Both controllers that use this trait (Preview\Render, Builder\Save) extend
 * Magento\Backend\App\Action, an AbstractAction. For AbstractAction
 * controllers, Magento\Backend\App\Request\BackendValidator::validate()
 * enforces CSRF by calling $action->_processUrlKeys() — the framework's
 * standard admin form-key check, which reads the `form_key` REQUEST PARAM
 * that the admin client appends to the request URL/query, before execute()
 * ever runs. That validator does NOT consult
 * CsrfAwareActionInterface::validateForCsrf() / createCsrfValidationException()
 * for AbstractAction controllers, so the two methods below are never invoked
 * by the current dispatch. They exist only to satisfy the interface contract,
 * in case a controller here is ever refactored onto a plain ActionInterface
 * (where CsrfAwareActionInterface would become the active guard).
 *
 * CSRF is NOT disabled: each controller also performs a redundant,
 * timing-safe form_key check first thing in execute(), against the value
 * carried inside the JSON body (see isFormKeyValid() in Preview\Render and
 * Builder\Save) — a belt-and-braces check on top of the framework's param
 * check above, since a raw JSON body is otherwise not something the
 * param-based check inspects.
 */
trait JsonBodyCsrf
{
    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        return null;
    }

    public function validateForCsrf(RequestInterface $request): ?bool
    {
        // Never called by BackendValidator for AbstractAction controllers (see
        // the trait docblock above) — this return value is unreachable in the
        // current dispatch. Kept non-null only so the interface is implemented
        // correctly if this trait is ever reused on a non-AbstractAction
        // controller, where it would become the active mechanism.
        return true;
    }
}
