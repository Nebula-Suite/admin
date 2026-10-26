<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Controller\Adminhtml\Merchandiser;

use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Psr\Log\LoggerInterface;
use Nebula\Merchandiser\Controller\Adminhtml\AbstractJsonAction;
use Nebula\Merchandiser\Model\Assignment\Reader;
use Nebula\Merchandiser\Model\Assignment\Writer;
use Nebula\Merchandiser\Model\Index\StorefrontFreshness;
use Nebula\Merchandiser\Model\Preference\UserPreferences;

/**
 * Save a merchandising diff. `nebula/merchandiser/save`.
 *
 * The request body is `{category_id, moved, added, place, move, removed}`, and
 * `removed` is the only thing that deletes. `place` adds products without
 * saying where, for the category tab, which shows a filtered page and so cannot
 * know the category's real extremes. This endpoint replaces posting the category form
 * to reorder products, which is what made a rename delete 247 assignments.
 *
 * **The response says whether a shopper can see it yet.** The write invalidates
 * the category index rather than reindexing, so there is a window where the
 * assignment table is right and the storefront is not. `storefront` reports it,
 * and reports nothing at all when the index is current.
 *
 * **The response is read back out of the database, not echoed from the
 * request.** The project rule after D10 is that a save is verified by reading
 * the rows, and here it is built into the response shape rather than left to
 * whoever writes the test: the client re-renders from what the database now
 * holds, so a write that silently did not land shows up immediately.
 *
 * **In a store view, the positions are that store view's.** The page shows the
 * store view's order when it has one, so the diff it sends is in that order and
 * is written there; see {@see Writer::apply()} for what still reaches the category.
 */
class Save extends AbstractJsonAction implements HttpPostActionInterface
{
    public function __construct(
        Context $context,
        JsonFactory $jsonFactory,
        LoggerInterface $logger,
        private readonly Writer $writer,
        private readonly StorefrontFreshness $freshness,
        private readonly Reader $reader,
        private readonly UserPreferences $preferences
    ) {
        parent::__construct($context, $jsonFactory, $logger);
    }

    protected function handle(): array
    {
        $body = $this->jsonBody();
        $categoryId = (int) ($body['category_id'] ?? $this->getRequest()->getParam('category_id'));

        $written = $this->writer->apply($categoryId, [
            'moved' => is_array($body['moved'] ?? null) ? $body['moved'] : [],
            'added' => is_array($body['added'] ?? null) ? $body['added'] : [],
            'place' => is_array($body['place'] ?? null) ? array_values($body['place']) : [],
            'move' => is_array($body['move'] ?? null) ? $body['move'] : [],
            'removed' => is_array($body['removed'] ?? null) ? array_values($body['removed']) : [],
        ], $this->storeId());

        $rows = $this->reader->page(
            $categoryId,
            (int) ($body['page'] ?? 1),
            (int) ($body['page_size'] ?? 0) ?: $this->preferences->effective()['page_size'],
            $this->storeId()
        );

        // `rows`, not `page`: the `page` endpoint uses that key for the page
        // *number*, and one word meaning both a number and a payload is how a
        // client ends up reading the wrong half of a response.
        return ['written' => $written, 'rows' => $rows, 'storefront' => $this->freshness->report()];
    }
}
