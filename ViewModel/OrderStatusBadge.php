<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel;

use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Sales\Model\ResourceModel\Order\Status\CollectionFactory;

class OrderStatusBadge implements ArgumentInterface
{
    /** @var array<string, string> */
    private const STATUS_TONES = [
        'pending' => 'warning',
        'pending_payment' => 'warning',
        'pending_paypal' => 'warning',
        'processing' => 'info',
        'complete' => 'success',
        'closed' => 'neutral',
        'canceled' => 'error',
        'holded' => 'warning',
        'payment_review' => 'warning',
        // Fraud may be assigned to processing as well as payment_review.
        'fraud' => 'error',
        // PayPal installs these statuses without state assignments. A canceled
        // reversal restores the payment; it does not mean the order is complete.
        'paypal_reversed' => 'error',
        'paypal_canceled_reversal' => 'info',
    ];

    /** @var array<string, string> */
    private const STATE_TONES = [
        'new' => 'warning',
        'pending_payment' => 'warning',
        'processing' => 'info',
        'complete' => 'success',
        'closed' => 'neutral',
        'canceled' => 'error',
        'holded' => 'warning',
        'payment_review' => 'warning',
    ];

    /** @var array<string, list<string>>|null */
    private ?array $statusStates = null;

    public function __construct(
        private readonly CollectionFactory $statusCollectionFactory
    ) {
    }

    public function getTone(string $status, ?string $state = null): string
    {
        if (isset(self::STATUS_TONES[$status])) {
            return self::STATUS_TONES[$status];
        }
        if ($state !== null && isset(self::STATE_TONES[$state])) {
            return self::STATE_TONES[$state];
        }

        // The sales grid contains status but not state. Load assignments once
        // for custom statuses, rather than loading an order for every row.
        $tones = [];
        foreach ($this->getStatusStates()[$status] ?? [] as $assignedState) {
            $tones[] = self::STATE_TONES[$assignedState] ?? 'neutral';
        }
        $tones = array_values(array_unique($tones));

        // A status assigned to conflicting states has no single safe colour.
        return count($tones) === 1 ? $tones[0] : 'neutral';
    }

    /** @return array<string, list<string>> */
    private function getStatusStates(): array
    {
        if ($this->statusStates === null) {
            $this->statusStates = [];
            $rows = $this->statusCollectionFactory->create()->joinStates()->getData();
            foreach ($rows as $row) {
                $status = (string) ($row['status'] ?? '');
                $state = (string) ($row['state'] ?? '');
                if ($status !== '' && $state !== '') {
                    $this->statusStates[$status][] = $state;
                }
            }
        }

        return $this->statusStates;
    }
}
