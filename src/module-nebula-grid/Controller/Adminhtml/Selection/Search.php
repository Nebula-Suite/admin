<?php

declare(strict_types=1);

namespace Nebula\Grid\Controller\Adminhtml\Selection;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Session\SessionManagerInterface;
use Nebula\Component\Model\Selection\SelectionSourceRegistry;

/**
 * Generic, paginated selection search. `nebula/selection/search?source=<alias>&q=&page=`
 * dispatches to the registered SelectionSource. Returns { items, hasMore } so the
 * picker can browse, filter, and load further pages of a large result set.
 *
 * THE SESSION IS CLOSED BEFORE ANY WORK HAPPENS, and that is a performance fix rather than a
 * detail. Redis session locking is on, so every admin request holds an exclusive lock on the
 * signed-in admin's session for its whole lifetime and concurrent requests from one page cannot
 * overlap. Measured on nebula-dev (#252): one request 73ms, eight sequentially 559ms, eight in
 * PARALLEL 1195ms — parallel is twice as slow as sequential, because the lock polling is paid on
 * top of the serialisation. Eight static files in parallel took 88ms, so nothing about the browser
 * or the connection explains it. It also degrades sharply rather than gracefully: repeated fan-out
 * pushed individual requests past twenty seconds.
 *
 * WHAT MAKES IT SAFE HERE, and what to check before copying it elsewhere:
 *
 *   * The ACL check is `_isAllowed()`, which runs during dispatch, before `execute()`.
 *   * `Backend\App\Action\Plugin\Authentication` prolongs the session and refreshes the ACL before
 *     `proceed()`, so both have already been written by the time this runs and `writeClose()`
 *     persists them rather than discarding them.
 *   * Nothing below writes to the session. This action returns JSON, adds no message and rotates
 *     no form key. AFTER `writeClose()` SUCH A WRITE IS SILENTLY LOST, which is exactly the kind of
 *     failure that shows up as an occasionally missing toast and is never traced back to here.
 *
 * That last point is a contract this controller cannot enforce on its callees: a
 * `SelectionSourceInterface` implementation in another package could add a message. None of the
 * three shipped here does, and the interface's docblock now says so.
 */
class Search extends Action implements HttpGetActionInterface
{
    /** Hard server-side ceiling per page. */
    private const MAX_LIMIT = 100;

    public function __construct(
        Context $context,
        private readonly JsonFactory $jsonFactory,
        private readonly SelectionSourceRegistry $registry,
        private readonly SessionManagerInterface $session
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        // Release the admin session lock before any work, so concurrent picker requests from one
        // page overlap instead of queueing. See the class docblock for why this is safe here.
        $this->session->writeClose();

        $result = $this->jsonFactory->create();
        $sourceAlias = (string) $this->getRequest()->getParam('source', '');

        if (!$this->registry->has($sourceAlias)) {
            return $result->setData(['items' => [], 'hasMore' => false]);
        }
        $source = $this->registry->get($sourceAlias);

        $query = (string) $this->getRequest()->getParam('q', '');
        $page = max(1, (int) $this->getRequest()->getParam('page', 1));
        $rawLimit = (int) $this->getRequest()->getParam('limit', 50);
        $limit = max(1, min($rawLimit, self::MAX_LIMIT));

        $exclude = (string) $this->getRequest()->getParam('exclude', '');
        $excludeValues = $exclude !== '' ? array_map('trim', explode(',', $exclude)) : [];

        // Fetch one extra row to know whether a further page exists.
        $rows = $source->search($query, $page, $limit + 1, $excludeValues);
        $hasMore = count($rows) > $limit;
        if ($hasMore) {
            $rows = array_slice($rows, 0, $limit);
        }

        return $result->setData(['items' => $rows, 'hasMore' => $hasMore]);
    }

    /**
     * ACL is the resource declared by the requested source. Unknown or missing
     * source is denied.
     *
     * @return bool
     */
    // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore
    protected function _isAllowed(): bool
    {
        $sourceAlias = (string) $this->getRequest()->getParam('source', '');
        if (!$this->registry->has($sourceAlias)) {
            return false;
        }

        return $this->_authorization->isAllowed($this->registry->get($sourceAlias)->getAclResource());
    }
}
