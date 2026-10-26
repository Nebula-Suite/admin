<?php

declare(strict_types=1);

namespace Nebula\System\Model\ResourceModel\Bulk\Grid;

use Magento\Authorization\Model\UserContextInterface;
use Magento\AsynchronousOperations\Model\BulkStatus\CalculatedStatusSql;
use Magento\AsynchronousOperations\Model\StatusMapper;
use Magento\AsynchronousOperations\Ui\Component\DataProvider\SearchResult;
use Magento\Framework\Data\Collection\Db\FetchStrategyInterface;
use Magento\Framework\Data\Collection\EntityFactoryInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Model\ResourceModel\AbstractResource;
use Psr\Log\LoggerInterface;

/**
 * Bulk Actions grid collection.
 *
 * Core's own `SearchResult` is kept for everything that matters — the
 * calculated `status` subquery, the status filter that has to become a HAVING,
 * and the mapping of operation statuses onto bulk statuses. Only the visibility
 * clause is rebuilt, and only because of operator precedence.
 *
 * Core writes it as
 *
 *     ->where('user_id=?', $id)->where('user_type=?', ADMIN)->orWhere('user_type=?', INTEGRATION)
 *
 * which SQL reads as `(user_id = ? AND user_type = ADMIN) OR user_type = INTEGRATION`.
 * Any filter the grid appends is ANDed on at the end, so it constrains the
 * second branch only and the admin's own rows come back whatever you filtered
 * on. Measured rather than inferred: filtering Description down to a value one
 * row has returned all seven, and filtering User Type to Integration, which no
 * row is, returned all seven as well. Status looked like it worked, and only
 * because HAVING applies after the whole WHERE.
 *
 * The same two branches here, parenthesised, so an appended filter narrows both.
 */
class Collection extends SearchResult
{
    /**
     * @var UserContextInterface
     */
    private UserContextInterface $currentUserContext;

    /**
     * @var CalculatedStatusSql
     */
    private CalculatedStatusSql $currentCalculatedStatusSql;

    /**
     * Both fields are assigned before `parent::__construct()`, the way core
     * assigns its own: the collection base calls `_initSelect()` from inside
     * the constructor, so anything that clause needs has to exist first.
     *
     * @param EntityFactoryInterface $entityFactory
     * @param LoggerInterface $logger
     * @param FetchStrategyInterface $fetchStrategy
     * @param ManagerInterface $eventManager
     * @param UserContextInterface $userContextInterface
     * @param StatusMapper $statusMapper
     * @param CalculatedStatusSql $calculatedStatusSql
     * @param string $mainTable
     * @param AbstractResource $resourceModel Mirrors the parent's own declaration, which is what
     *        `setup:di:compile` validates: Magento's ConstructorIntegrity compares the type we
     *        declare for each forwarded argument against the type the parent declares for the same
     *        position, and only an exact FQCN match or a subclass passes. Narrowing this to
     *        `string|null` (which is what the value actually is, since the parent defaults it to
     *        null and hands it to a collection that resolves it) failed compilation for the whole
     *        install, not just this class.
     * @param string $identifierName
     * @SuppressWarnings(PHPMD.ExcessiveParameterList)
     */
    public function __construct(
        EntityFactoryInterface $entityFactory,
        LoggerInterface $logger,
        FetchStrategyInterface $fetchStrategy,
        ManagerInterface $eventManager,
        UserContextInterface $userContextInterface,
        StatusMapper $statusMapper,
        CalculatedStatusSql $calculatedStatusSql,
        $mainTable = 'magento_bulk',
        $resourceModel = null,
        $identifierName = 'uuid'
    ) {
        $this->currentUserContext = $userContextInterface;
        $this->currentCalculatedStatusSql = $calculatedStatusSql;

        parent::__construct(
            $entityFactory,
            $logger,
            $fetchStrategy,
            $eventManager,
            $userContextInterface,
            $statusMapper,
            $calculatedStatusSql,
            $mainTable,
            $resourceModel,
            $identifierName
        );
    }

    /**
     * @inheritdoc
     */
    protected function _initSelect()
    {
        $this->getSelect()->from(
            ['main_table' => $this->getMainTable()],
            [
                '*',
                'status' => $this->currentCalculatedStatusSql->get($this->getTable('magento_operation')),
            ]
        )->where(
            '(main_table.user_id = ? AND main_table.user_type = ' . UserContextInterface::USER_TYPE_ADMIN . ')'
            . ' OR main_table.user_type = ' . UserContextInterface::USER_TYPE_INTEGRATION,
            $this->currentUserContext->getUserId()
        );

        return $this;
    }
}
