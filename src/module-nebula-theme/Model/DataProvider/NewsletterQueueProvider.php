<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\DataProvider;

use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Newsletter\Model\QueueFactory;
use Nebula\Component\Api\V1\DataProviderInterface;

/**
 * Loads a newsletter queue into the NebulaForm fields. Field keys match the
 * stock save controller params (start_at, stores, subject, sender_name,
 * sender_email, text, styles), so the converted form posts to the stock
 * newsletter/queue/save unchanged.
 *
 * start_at is stored in UTC; it is converted to the configured store timezone
 * for the datetime picker, mirroring the stock form. The datetime field then
 * posts it back in the admin-locale format the stock parser expects.
 */
class NewsletterQueueProvider implements DataProviderInterface
{
    public function __construct(
        private readonly QueueFactory $queueFactory,
        private readonly TimezoneInterface $timezone
    ) {
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function getData(array $config, array $params = []): array
    {
        $entityId = $params['entityId'] ?? null;

        if ($entityId === null) {
            return [];
        }

        $queue = $this->queueFactory->create()->load((int) $entityId);

        if (!$queue->getId()) {
            return [];
        }

        $startAt = (string) $queue->getQueueStartAt();
        $startAtLocal = '';
        if ($startAt !== '' && $startAt !== '0000-00-00 00:00:00') {
            try {
                $startAtLocal = $this->timezone
                    ->date(new \DateTime($startAt, new \DateTimeZone('UTC')))
                    ->format('Y-m-d H:i:s');
            } catch (\Exception) {
                $startAtLocal = '';
            }
        }

        return [
            'queue_id' => $queue->getId(),
            'start_at' => $startAtLocal,
            'stores' => $queue->getStores(),
            'subject' => $queue->getNewsletterSubject(),
            'sender_name' => $queue->getNewsletterSenderName(),
            'sender_email' => $queue->getNewsletterSenderEmail(),
            'text' => $queue->getNewsletterText(),
            'styles' => $queue->getNewsletterStyles(),
        ];
    }
}
