<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Controller\Adminhtml;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;

/**
 * Shared plumbing for the merchandiser's JSON endpoints: one envelope, one ACL,
 * one place where an exception stops being an exception.
 *
 * **ACL is `Magento_Catalog::categories`**, the resource that already guards
 * editing a category. Merchandising is editing a category, so a role that could
 * do it before can do it here with nothing re-granted. Adding a new resource
 * would mean every existing role silently loses the feature on upgrade.
 *
 * **The envelope is always `{success: bool, ...}`.** A caller checks one field.
 * A `LocalizedException` becomes a message the admin is meant to read; anything
 * else is logged in full and reported as a generic failure, because the text of
 * a `PDOException` is not something to hand to a browser.
 */
abstract class AbstractJsonAction extends Action
{
    public const ADMIN_RESOURCE = 'Magento_Catalog::categories';

    public function __construct(
        Context $context,
        private readonly JsonFactory $jsonFactory,
        protected readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute(): Json
    {
        try {
            return $this->json(['success' => true] + $this->handle());
        } catch (LocalizedException $e) {
            return $this->json(['success' => false, 'message' => $e->getMessage()]);
        } catch (\Throwable $e) {
            $this->logger->error('Nebula merchandiser: ' . static::class . ' failed', ['exception' => $e]);

            return $this->json([
                'success' => false,
                'message' => (string) __('Something went wrong. The details are in the exception log.'),
            ]);
        }
    }

    /**
     * @return array<string, mixed> merged into the success envelope
     * @throws LocalizedException
     */
    abstract protected function handle(): array;

    /**
     * The category this request is about.
     *
     * @throws LocalizedException
     */
    protected function categoryId(): int
    {
        $categoryId = (int) $this->getRequest()->getParam('category_id');
        if ($categoryId <= 0) {
            throw new LocalizedException(__('A category is required.'));
        }

        return $categoryId;
    }

    /**
     * Store scope for the *data* on the cards, and for the order where a store
     * view has one of its own. Never for membership: an assignment is global, and
     * reading it per store is how the tab this replaces came to show 32 of 347
     * products.
     */
    protected function storeId(): int
    {
        return max(0, (int) $this->getRequest()->getParam('store', 0));
    }

    /**
     * A POST body sent as JSON rather than as form fields, which is what the
     * merchandiser's fetch calls send.
     *
     * @return array<string, mixed>
     */
    protected function jsonBody(): array
    {
        $raw = (string) $this->getRequest()->getContent();
        if ($raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param array<string, mixed> $data
     */
    private function json(array $data): Json
    {
        return $this->jsonFactory->create()->setData($data);
    }
}
