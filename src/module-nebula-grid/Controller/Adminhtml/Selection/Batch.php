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
 * One request, every source. `nebula/selection/batch?q=&sources=a,b,c&limit=` runs the same query
 * against each requested SelectionSource and returns their first pages together, keyed by alias.
 *
 * WHY THIS EXISTS ALONGSIDE Search. A picker that fans one query out to N sources — the Cmd-K
 * palette does eight — used to fire N separate requests. Even with the session lock released
 * ({@see Search}), each still pays a full admin bootstrap, so eight settled-query requests cost
 * eight bootstraps and starve one another. Measured on nebula-dev (#252): eight in parallel 1195ms.
 * Collapsing them into one request is one bootstrap and one lock acquisition — ~70ms plus a few ms
 * per source. `Search` stays for the single-source case (load-more pagination of one list); this is
 * the first-page fan-out.
 *
 * ACL IS PER SOURCE. The endpoint's own gate is `Magento_Backend::admin` — any signed-in admin may
 * ask — but each source is then filtered by its own `getAclResource()`. A source the admin cannot
 * access, or an alias that is not registered, is omitted from `results` rather than failing the
 * whole batch or revealing that it exists.
 *
 * THE PRESENT KEYS ARE THE WITNESS, deliberately. A caller reads which sources answered from the
 * keys in `results`, not from the request: ask for eight, get five keys back, and those five are
 * exactly the ones that answered. This is the soft-failure shape on purpose, so read it right — an
 * ALLOWED source with no matches still appears, with an empty `items`, so "answered with nothing"
 * (key present, empty) is distinguishable from "not answered" (key absent). What is NOT
 * distinguishable, by design, is denied from unknown: both are simply absent, so a role cannot probe
 * which sources exist by watching which aliases a batch drops.
 *
 * THE SESSION IS CLOSED BEFORE ANY SOURCE RUNS, for the reason {@see Search} documents at length:
 * Redis session locking serialises concurrent admin requests, so the lock is released before the
 * work. It is safe here for the same reasons — the ACL is resolved during dispatch and in the loop
 * below, and nothing here writes to the session. `SelectionSourceInterface` requires the same of
 * its implementations, and this now calls several of them per request behind one `writeClose()`.
 */
class Batch extends Action implements HttpGetActionInterface
{
    /** Any signed-in admin may call the endpoint; each source is authorised individually below. */
    public const ADMIN_RESOURCE = 'Magento_Backend::admin';

    /** Hard server-side ceiling per source page. */
    private const MAX_LIMIT = 100;

    /** Most sources one request may fan out to, so a single call cannot ask for unbounded work. */
    private const MAX_SOURCES = 20;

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
        // Release the admin session lock before any source runs, so this one request does not hold
        // the lock across N searches. See the class docblock and Search for why this is safe.
        $this->session->writeClose();

        $result = $this->jsonFactory->create();

        $query = (string) $this->getRequest()->getParam('q', '');
        $rawLimit = (int) $this->getRequest()->getParam('limit', 10);
        $limit = max(1, min($rawLimit, self::MAX_LIMIT));

        $aliases = $this->requestedSources();

        $results = [];
        foreach ($aliases as $alias) {
            if (!$this->registry->has($alias)) {
                continue;
            }
            $source = $this->registry->get($alias);
            if (!$this->_authorization->isAllowed($source->getAclResource())) {
                continue;
            }

            // Fetch one extra row to know whether a further page exists, exactly as Search does; the
            // client pages further with Search when it wants more of one source.
            $rows = $source->search($query, 1, $limit + 1, []);
            $hasMore = count($rows) > $limit;
            if ($hasMore) {
                $rows = array_slice($rows, 0, $limit);
            }

            $results[$alias] = ['items' => $rows, 'hasMore' => $hasMore];
        }

        return $result->setData(['results' => $results]);
    }

    /**
     * The requested aliases: a comma-separated `sources` param, trimmed, de-duplicated, empties
     * dropped, and capped at MAX_SOURCES.
     *
     * @return string[]
     */
    private function requestedSources(): array
    {
        $raw = (string) $this->getRequest()->getParam('sources', '');
        if ($raw === '') {
            return [];
        }

        $aliases = array_values(array_unique(array_filter(array_map('trim', explode(',', $raw)))));

        return array_slice($aliases, 0, self::MAX_SOURCES);
    }

    /**
     * The endpoint is open to any signed-in admin; per-source authorisation happens in execute().
     * Overridden explicitly so the base class does not gate the whole batch on a single resource.
     *
     * @return bool
     */
    // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore
    protected function _isAllowed(): bool
    {
        return $this->_authorization->isAllowed(self::ADMIN_RESOURCE);
    }
}
