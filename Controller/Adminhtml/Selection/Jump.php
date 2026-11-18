<?php

declare(strict_types=1);

namespace Nebula\Grid\Controller\Adminhtml\Selection;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Session\SessionManagerInterface;
use Nebula\Component\Model\Selection\JumpResolver;

/**
 * The Cmd-K jump: `nebula/selection/jump?q=` returns the records a pasted admin URL, an increment
 * id or a SKU names, as `{ items: [{ source, item }] }`.
 *
 * The action itself is open to any admin, because a jump spans sources and no single resource
 * covers them. The permission is checked per hit instead, inside {@see JumpResolver}, against the
 * resource each source declares, so a record the role may not open is never returned.
 *
 * The session is closed first for the reason {@see Search} gives: this request runs alongside the
 * palette's per source searches, and nothing below writes to the session.
 */
class Jump extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_Backend::admin';

    /**
     * @param Context $context
     * @param JsonFactory $jsonFactory
     * @param JumpResolver $resolver
     * @param SessionManagerInterface $session
     */
    public function __construct(
        Context $context,
        private readonly JsonFactory $jsonFactory,
        private readonly JumpResolver $resolver,
        private readonly SessionManagerInterface $session
    ) {
        parent::__construct($context);
    }

    /**
     * @return \Magento\Framework\Controller\Result\Json
     */
    public function execute()
    {
        $this->session->writeClose();

        $query = (string) $this->getRequest()->getParam('q', '');

        return $this->jsonFactory->create()->setData(['items' => $this->resolver->resolve($query)]);
    }
}
